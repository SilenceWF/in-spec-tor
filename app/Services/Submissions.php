<?php

namespace App\Services;

use App\Forms\Definition;
use App\Models\Attachment;
use App\Models\Form;
use App\Models\Site;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The life of a submission: draft → submitted (editable) → locked by an admin. Every state after
 * the first submit is kept as a revision, and every action is in the audit log.
 * Nothing here deletes a submission: an admin can only delete it softly.
 */
class Submissions
{
    /** A drawn signature: a PNG data URL no bigger than this many bytes. */
    public const SIGNATURE_MAX_BYTES = 600_000;

    /**
     * Save a form's answers: as a draft (nothing is required, unusable values are dropped) or for
     * real (everything is checked and problems are reported). Creates the submission when
     * $submission is null. Photos are uploaded one by one with attachPhoto(); a drawn signature
     * arrives in $input['__signatures'][field], or the signer's saved signature is requested with
     * $input['__signature_profile'][field]. How each checklist was answered ("all compliant" in one
     * tap, or item by item) arrives in $input['__methods'][field] and is kept in answers._meta.
     *
     * @throws ValidationException
     */
    public function save(?Submission $submission, ?Form $form, array $input, User $actor, bool $final): Submission
    {
        $form ??= $submission->form;
        $def = $submission ? $submission->definition() : $form->definition();
        $existing = (array) ($submission?->answers ?? []);
        $inspector = $submission?->submitter ?? $actor;

        [$answers, $signatures, $errors] = $this->clean($def, $input, $existing, $final, $inspector, $submission, $actor);
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $isNew = $submission === null;
        $wasStatus = $submission?->status;

        $submission = DB::transaction(function () use ($submission, $form, $def, $answers, $signatures, $actor, $final) {
            if ($submission) {
                // Re-read inside the transaction: a reviewer may have opened (and so locked) it a moment ago.
                $submission->refresh();
                if ($submission->isLocked() && ! $actor->isAdmin()) {
                    throw ValidationException::withMessages(['locked' => __('ui.submission.locked_reviewed')]);
                }
            }
            if (! $submission) {
                $submission = Submission::create([
                    'reference' => $form->nextNumber(),
                    'form_id' => $form->id,
                    'form_version_id' => $form->current_version_id,
                    'submitter_id' => $actor->id,
                    'answers' => [],
                    'status' => Submission::DRAFT,
                ]);
            }

            foreach ($signatures as $key => $png) {
                $answers[$key] = $this->storeSignature($submission, $key, $png, $actor)->id;
            }

            $previous = (array) $submission->answers;
            $status = $final && $submission->isDraft() ? Submission::SUBMITTED : $submission->status;
            $submission->fill($this->derived($def, $answers, $submission->submitter ?? $actor) + [
                'answers' => $answers,
                'status' => $status,
                'submitted_at' => $submission->submitted_at ?? ($status === Submission::SUBMITTED ? now() : null),
            ])->save();

            // Drafts are work in progress; from the first real submit every save is a revision.
            if ($submission->status !== Submission::DRAFT) {
                $this->revise($submission, $actor, $previous);
            }

            return $submission->refresh();
        });

        $action = match (true) {
            $isNew && ! $final => 'submission.draft_created',
            $isNew && $final, $wasStatus === Submission::DRAFT && $final => 'submission.submitted',
            $wasStatus === Submission::DRAFT => 'submission.draft_saved',
            default => 'submission.updated',
        };
        if ($action !== 'submission.draft_saved') {
            Audit::log($action, $submission, ['reference' => $submission->reference, 'revision' => $submission->revision, 'deviation' => $submission->has_deviation], $actor);
        }

        return $submission;
    }

    /**
     * Check the answers on the server: required fields, conditions, types, options and the
     * checklist. Returns [answers, new signatures by field key (PNG bytes), errors by "data.key"].
     */
    public function clean(Definition $def, array $input, array $existing, bool $final, User $inspector, ?Submission $submission = null, ?User $actor = null): array
    {
        $actor ??= $inspector;
        // How the answers were given: kept with the record so QA can see it (never shown as an answer).
        $meta = ['methods' => [], 'signatures' => [], 'reused' => [], 'erp' => []];
        $oldMeta = (array) ($existing['_meta'] ?? []);
        $data = [];
        $errors = [];
        $signatures = [];
        // Photos already uploaded to this submission, by field. They can be added, never taken out.
        $ownPhotos = $submission
            ? $submission->attachments()->where('kind', Attachment::PHOTO)->get(['id', 'field_key'])->groupBy('field_key')->map(fn ($g) => $g->pluck('id')->all())->all()
            : [];
        $ownSignatures = $submission ? $submission->attachments()->where('kind', Attachment::SIGNATURE)->pluck('id')->all() : [];

        $claimedSites = $def->claimedSiteFields();
        foreach ($def->fields() as $key => $f) {
            if ($f['type'] === 'note' || ! $def->applies($f, $data)) {
                continue;
            }
            $label = loc($f['label']);
            $required = $def->isRequired($f, $data);
            $fail = function (string $why) use (&$errors, $final, $key, $label): void {
                if ($final) {
                    $errors["data.$key"] = __('forms.errors.'.$why, ['field' => $label]);
                }
            };

            switch ($f['type']) {
                case 'site':
                    // A site set by the document-number row comes from that row (below); otherwise it is a plain choice.
                    if (in_array($key, $claimedSites, true)) {
                        break;
                    }
                    $value = trim((string) ($input[$key] ?? ''));
                    if ($value === '') {
                        if ($required) {
                            $fail('required');
                        }

                        break;
                    }
                    if (! $this->siteUsable($value, $existing[$key] ?? null)) {
                        $fail('invalid');

                        break;
                    }
                    $data[$key] = $value;

                    break;

                case 'document':
                    $value = trim((string) ($input[$key] ?? ''));
                    if ($value === '') {
                        if ($required) {
                            $fail('required');
                        }

                        break;
                    }
                    // PREFIX-SITECODE-NUMBER, e.g. ΤΔΑ-Ν25-56217: a known prefix, an existing site, digits.
                    if (! preg_match('/^([\p{L}\p{N}]{1,10})-([\p{L}\p{N}]{1,12})-([0-9]{1,10})$/u', $value, $m)) {
                        $fail('invalid');

                        break;
                    }
                    [$prefix, $code] = [mb_strtoupper($m[1]), mb_strtoupper($m[2])];
                    $kept = ($existing[$key] ?? null) === $prefix.'-'.$code.'-'.$m[3];
                    if ((! in_array($prefix, $f['prefixes'], true) && ! $kept) || ! $this->siteUsable($code, $existing[$f['site_field']] ?? null)) {
                        $fail('invalid');

                        break;
                    }
                    $data[$key] = $prefix.'-'.$code.'-'.$m[3];
                    if ($f['site_field']) {
                        $data[$f['site_field']] = $code;
                    }

                    break;

                case 'user':
                    $data[$key] = (string) ($existing[$key] ?? $inspector->name);

                    break;

                case 'checklist':
                    $in = (array) ($input[$key] ?? []);
                    $values = [];
                    foreach ($f['items'] as $item) {
                        $v = $in[$item['key']] ?? null;
                        if (is_string($v) && in_array($v, Definition::CHECK_VALUES, true)) {
                            $values[$item['key']] = $v;
                        }
                    }
                    // "Everything compliant" in one tap. Only honoured when nothing was marked otherwise,
                    // so a tampered request can never turn a ΟΧΙ into a ΝΑΙ.
                    if ($f['confirm_all'] && ($input['__methods'][$key] ?? null) === 'all' && ! array_diff($values, ['yes'])) {
                        $values = array_fill_keys(array_column($f['items'], 'key'), 'yes');
                        $meta['methods'][$key] = 'all';
                    } elseif ($values) {
                        $meta['methods'][$key] = 'items';
                    }
                    if ($final && count($values) < count($f['items'])) {
                        $errors["data.$key"] = __('forms.errors.checklist', ['field' => $label, 'missing' => count($f['items']) - count($values)]);
                    }
                    if ($values) {
                        $data[$key] = $values;
                        // A section carried over from an earlier document keeps its note until it is answered differently.
                        if (isset($oldMeta['reused'][$key]) && $values == ($existing[$key] ?? null)) {
                            $meta['reused'][$key] = $oldMeta['reused'][$key];
                            $meta['methods'][$key] = $oldMeta['methods'][$key] ?? $meta['methods'][$key] ?? 'items';
                        }
                    }

                    break;

                case 'photos':
                    $mine = $ownPhotos[$key] ?? [];
                    $posted = array_map('intval', (array) (($input['__photos'] ?? [])[$key] ?? []));
                    $kept = array_values(array_unique(array_merge(
                        array_values(array_intersect(array_map('intval', (array) ($existing[$key] ?? [])), $mine)),
                        array_values(array_intersect($posted, $mine)),
                    )));
                    if ($kept) {
                        $data[$key] = $kept;
                    }
                    if ($required && ! $kept) {
                        $fail('required');
                    }

                    break;

                case 'signature':
                    $raw = $input['__signatures'][$key] ?? null;
                    if (is_string($raw) && $raw !== '') {
                        $png = $this->decodeSignature($raw);
                        if ($png === null) {
                            $fail('signature');
                        } else {
                            $signatures[$key] = $png;
                            $meta['signatures'][$key] = 'drawn';
                        }
                    } elseif (! empty($input['__signature_profile'][$key])) {
                        // The signer's own saved signature, applied on purpose (one tap). Never somebody else's.
                        $png = $actor->id === $inspector->id ? app(UserSignature::class)->bytes($actor) : null;
                        if ($png === null) {
                            $fail('signature');
                        } else {
                            $signatures[$key] = $png;
                            $meta['signatures'][$key] = 'profile';
                        }
                    } elseif (isset($existing[$key]) && in_array((int) $existing[$key], $ownSignatures, true)) {
                        $data[$key] = (int) $existing[$key];
                        if (isset($oldMeta['signatures'][$key])) {
                            $meta['signatures'][$key] = $oldMeta['signatures'][$key];
                        }
                    } elseif ($required) {
                        $fail('required');
                    }

                    break;

                default:
                    $value = $input[$key] ?? null;
                    if (is_string($value)) {
                        $value = trim($value);
                    }
                    if ($f['type'] === 'multi') {
                        $value = array_values(array_filter(array_map('strval', (array) ($value ?? [])), fn ($v) => $v !== ''));
                    }
                    if ($value === null || $value === '' || $value === []) {
                        if ($required) {
                            $fail('required');
                        }

                        break;
                    }
                    $allowed = array_column($f['options'], 'value');
                    $ok = match ($f['type']) {
                        'number' => is_numeric(str_replace(',', '.', (string) $value)),
                        'date' => is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false,
                        'datetime' => is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}$/', $value) && strtotime($value) !== false,
                        'choice' => in_array((string) $value, $allowed, true),
                        'multi' => ! array_diff($value, $allowed),
                        default => is_string($value) && mb_strlen($value) <= ($f['type'] === 'textarea' ? 10000 : 255),
                    };
                    if (! $ok) {
                        $fail('invalid');

                        break;
                    }
                    $data[$key] = match ($f['type']) {
                        'number' => str_replace(',', '.', (string) $value),
                        'datetime' => str_replace(' ', 'T', (string) $value),
                        default => $value,
                    };
            }
        }

        // Fields filled in from the ERP and left as they were (informational: who typed what).
        $erp = array_values(array_unique(array_filter(array_map('strval', (array) ($input['__erp'] ?? [])), fn ($k) => isset($data[$k]) && in_array($def->field($k)['type'] ?? '', ['text', 'choice'], true))));
        if ($erp) {
            $meta['erp'] = $erp;
        }
        $meta = array_filter($meta);
        if ($meta) {
            $data['_meta'] = $meta;
        }

        return [$data, $signatures, $errors];
    }

    /** A site that exists and is active (or the one the record already has, even if it was switched off since). */
    private function siteUsable(string $code, mixed $current): bool
    {
        return $code === $current || Site::query()->where('code', $code)->where('is_active', true)->exists();
    }

    /** Columns derived from the answers: title, site, date, deviation flag and the search text. */
    public function derived(Definition $def, array $answers, User $submitter): array
    {
        $title = $def->display($def->field($def->titleField()) ?? ['type' => 'text', 'options' => []], $answers[$def->titleField()] ?? null);
        $site = $def->siteField() ? ($answers[$def->siteField()] ?? null) : null;
        if (is_string($site) && ($siteDef = $def->field($def->siteField())) && $siteDef['type'] === 'site') {
            $site = Site::nameFor($site);
        }
        // A site chosen from a list is stored by its name in the company's default language, so lists and filters agree.
        if (is_string($site) && ($siteDef = $def->field($def->siteField())) && ! empty($siteDef['options'])) {
            foreach ($siteDef['options'] as $option) {
                if ($option['value'] === $site) {
                    $site = loc($option['label'], setting('default_locale', 'el'));
                }
            }
        }

        $inspectedAt = null;
        if ($dateKey = $def->dateField()) {
            $raw = $answers[$dateKey] ?? null;
            if ($raw) {
                $inspectedAt = Carbon::parse($raw, setting('timezone', 'Europe/Athens'))->utc();
            }
        }

        $parts = [$submitter->name];
        foreach ($def->fields() as $key => $f) {
            if (in_array($f['type'], ['text', 'textarea', 'number', 'choice', 'multi', 'date', 'datetime', 'user', 'document', 'site'], true)) {
                $parts[] = $def->display($f, $answers[$key] ?? null);
            }
        }

        return [
            'title' => Str::limit($title, 155, '…') ?: null,
            'site' => is_string($site) ? Str::limit($site, 250, '') : null,
            'inspected_at' => $inspectedAt,
            'has_deviation' => $def->hasDeviation($answers),
            'search_text' => self::fold(implode(' ', array_filter($parts))),
        ];
    }

    /** Lower case without accents (Greek is transliterated), the same on both sides of a search. */
    public static function fold(string $text): string
    {
        return Str::lower(Str::ascii($text));
    }

    /**
     * "Add another document to this vehicle": a new draft that already holds what does not change
     * from one document to the next (the fields the form marks with carry: true, usually the
     * vehicle, the carrier, the site and the vehicle checks). A carried checklist keeps a note
     * saying where it came from until it is answered differently.
     */
    public function startNext(Submission $source, User $actor): Submission
    {
        $form = $source->form;
        $def = $form->definition();
        $from = (array) $source->answers;
        $answers = [];
        $meta = ['methods' => [], 'reused' => []];
        foreach ($def->fields() as $key => $f) {
            if (empty($f['carry']) || ! isset($from[$key]) || ! in_array($f['type'], ['text', 'choice', 'checklist', 'number', 'multi', 'site'], true)) {
                continue;
            }
            $answers[$key] = $from[$key];
            if ($f['type'] === 'checklist') {
                $meta['methods'][$key] = $from['_meta']['methods'][$key] ?? 'items';
                $meta['reused'][$key] = $source->reference;
            }
        }
        if (array_filter($meta)) {
            $answers['_meta'] = array_filter($meta);
        }

        $draft = Submission::create([
            'reference' => $form->nextNumber(),
            'form_id' => $form->id,
            'form_version_id' => $form->current_version_id,
            'submitter_id' => $actor->id,
            'answers' => $answers,
            'status' => Submission::DRAFT,
        ] + $this->derived($def, $answers, $actor));
        Audit::log('submission.draft_created', $draft, ['reference' => $draft->reference, 'from' => $source->reference], $actor);

        return $draft;
    }

    /** Close a submission: its inspector can no longer edit it. $reason is "admin" (by hand) or "review". */
    public function lock(Submission $submission, User $actor, string $reason = Submission::LOCK_ADMIN): void
    {
        if ($submission->isLocked() || $submission->isDraft()) {
            return;
        }
        DB::transaction(function () use ($submission, $actor, $reason) {
            $submission->forceFill(['status' => Submission::LOCKED, 'locked_at' => now(), 'locked_by_id' => $actor->id, 'lock_reason' => $reason])->save();
            $this->revise($submission, $actor, (array) $submission->answers);
        });
        Audit::log('submission.locked', $submission, ['reference' => $submission->reference, 'reason' => $reason], $actor);
    }

    /**
     * A reviewer opened the inspection: from now on it is the record they saw, so it is locked.
     * A server action, not a permission: reviewers still cannot edit, delete or lock anything by hand.
     */
    public function lockForReview(Submission $submission, User $reviewer): void
    {
        if ($submission->trashed() || ! $submission->isSubmitted()) {
            return;
        }
        $this->lock($submission, $reviewer, Submission::LOCK_REVIEW);
    }

    public function unlock(Submission $submission, User $actor): void
    {
        if (! $submission->isLocked()) {
            return;
        }
        DB::transaction(function () use ($submission, $actor) {
            $submission->forceFill(['status' => Submission::SUBMITTED, 'locked_at' => null, 'locked_by_id' => null, 'lock_reason' => null])->save();
            $this->revise($submission, $actor, (array) $submission->answers);
        });
        Audit::log('submission.unlocked', $submission, ['reference' => $submission->reference], $actor);
    }

    /** Admin: delete softly. The record, its revisions and files stay and can be restored. */
    public function delete(Submission $submission, User $actor): void
    {
        $submission->forceFill(['deleted_by_id' => $actor->id])->save();
        $submission->delete();
        Audit::log('submission.deleted', $submission, ['reference' => $submission->reference], $actor);
    }

    public function restore(Submission $submission, User $actor): void
    {
        $submission->restore();
        $submission->forceFill(['deleted_by_id' => null])->save();
        Audit::log('submission.restored', $submission, ['reference' => $submission->reference], $actor);
    }

    /** Admin: remove one photo. It disappears from the form; the revisions still show what was there. */
    public function removeAttachment(Attachment $attachment, User $actor): void
    {
        $submission = $attachment->submission;
        Audit::log('attachment.removed', $submission, ['reference' => $submission->reference, 'name' => $attachment->name, 'field' => $attachment->field_key], $actor);
        $answers = (array) $submission->answers;
        if (isset($answers[$attachment->field_key]) && is_array($answers[$attachment->field_key])) {
            $answers[$attachment->field_key] = array_values(array_diff($answers[$attachment->field_key], [$attachment->id]));
            $submission->forceFill(['answers' => $answers])->save();
        }
        $attachment->delete();
    }

    private function revise(Submission $submission, User $actor, array $previous): SubmissionRevision
    {
        $number = (int) $submission->revisions()->max('number') + 1;
        $changed = collect(array_unique(array_merge(array_keys($previous), array_keys((array) $submission->answers))))
            ->filter(fn ($k) => json_encode($previous[$k] ?? null) !== json_encode($submission->answers[$k] ?? null))
            ->values()->all();
        $revision = SubmissionRevision::create([
            'submission_id' => $submission->id,
            'number' => $number,
            'answers' => $submission->answers,
            'changed' => $changed,
            'status' => $submission->status,
            'actor_id' => $actor->id,
            'created_at' => now(),
        ]);
        $submission->forceFill(['revision' => $number])->saveQuietly();

        return $revision;
    }

    /** Store one uploaded photo for a photos field. It joins the answers on the next save. */
    public function attachPhoto(Submission $submission, string $key, UploadedFile $file, User $actor): Attachment
    {
        $photo = $submission->attachments()->create([
            'field_key' => $key, 'kind' => Attachment::PHOTO, 'user_id' => $actor->id,
            'path' => $file->store('submissions/'.$submission->id, 'local'),
            'name' => Str::limit($file->getClientOriginalName(), 250, ''),
            'mime' => $file->getMimeType(), 'size' => $file->getSize(),
        ]);
        Audit::log('attachment.added', $submission, ['reference' => $submission->reference, 'field' => $key, 'name' => $photo->name], $actor);

        return $photo;
    }

    private function storeSignature(Submission $submission, string $key, string $png, User $actor): Attachment
    {
        $path = 'submissions/'.$submission->id.'/signature-'.Str::random(12).'.png';
        Storage::disk('local')->put($path, $png);

        return $submission->attachments()->create([
            'field_key' => $key, 'kind' => Attachment::SIGNATURE, 'user_id' => $actor->id,
            'path' => $path, 'name' => 'signature.png', 'mime' => 'image/png', 'size' => strlen($png),
        ]);
    }

    /** A drawn signature arrives as a PNG data URL. Returns the PNG bytes, or null if it is not a plain PNG. */
    private function decodeSignature(string $dataUrl): ?string
    {
        if (! str_starts_with($dataUrl, 'data:image/png;base64,') || strlen($dataUrl) > self::SIGNATURE_MAX_BYTES * 1.4) {
            return null;
        }
        $bytes = base64_decode(substr($dataUrl, 22), true);
        if ($bytes === false || strlen($bytes) > self::SIGNATURE_MAX_BYTES || ! str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            return null;
        }

        return $bytes;
    }
}
