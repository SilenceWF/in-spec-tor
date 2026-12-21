<?php

namespace App\Forms;

use App\Models\Site;

/** A read-only view of one normalised form definition (see Schema). */
class Definition
{
    /** The answers a checklist item can have. Labels come from the forms lang file. */
    public const CHECK_VALUES = ['yes', 'no', 'na'];

    /** The checklist answer that counts as a deviation. */
    public const DEVIATION = 'no';

    public function __construct(public readonly array $d) {}

    public function key(): string
    {
        return $this->d['key'];
    }

    public function name(): string
    {
        return loc($this->d['name']);
    }

    public function description(): string
    {
        return loc($this->d['description'] ?? null);
    }

    public function color(): string
    {
        return $this->d['color'] ?? '#0F766E';
    }

    public function icon(): string
    {
        return $this->d['icon'] ?? 'clipboard-check';
    }

    public function titleField(): string
    {
        return $this->d['title_field'];
    }

    public function siteField(): ?string
    {
        return $this->d['site_field'] ?? null;
    }

    /** The field holding the document (παραστατικό) number, shown big beside the reference. */
    public function documentField(): ?string
    {
        return $this->d['document_field'] ?? null;
    }

    /** Keys of the site fields that a document-number row sets (they are not asked as a question of their own). */
    public function claimedSiteFields(): array
    {
        return array_values(array_filter(array_map(fn ($f) => $f['site_field'] ?? null, $this->fieldsOfType('document'))));
    }

    public function dateField(): ?string
    {
        return $this->d['date_field'] ?? null;
    }

    public function steps(): array
    {
        return $this->d['steps'];
    }

    /** @return array<string, array> every field by key, in form order */
    public function fields(): array
    {
        return collect($this->d['steps'])->flatMap(fn ($s) => $s['fields'])->keyBy('key')->all();
    }

    public function field(string $key): ?array
    {
        return $this->fields()[$key] ?? null;
    }

    /** @return array<string, array> the fields of one type, by key */
    public function fieldsOfType(string $type): array
    {
        return array_filter($this->fields(), fn ($f) => $f['type'] === $type);
    }

    public function recordTitle(): string
    {
        return loc($this->d['record']['title'] ?? null) ?: $this->name();
    }

    /** The controlled form's code, e.g. "Ε13-1" (empty when the form has none). */
    public function recordCode(): string
    {
        return (string) ($this->d['record']['code'] ?? '');
    }

    /** The form's edition, e.g. "1_ 03/12/2026". */
    public function recordEdition(): string
    {
        return (string) ($this->d['record']['edition'] ?? '');
    }

    public function recordFooter(): string
    {
        return loc($this->d['record']['footer'] ?? null);
    }

    public function formatNumber(int $year, int $n): string
    {
        return preg_replace_callback('/\{(#+)\}/', fn ($m) => str_pad((string) $n, strlen($m[1]), '0', STR_PAD_LEFT),
            str_replace(['{YYYY}', '{YY}'], [(string) $year, substr((string) $year, -2)], $this->d['numbering']));
    }

    /** Is a field asked, given the answers so far? */
    public function applies(array $field, array $data): bool
    {
        $w = $field['when'] ?? null;
        if (! $w) {
            return true;
        }
        $value = $data[$w['field']] ?? null;
        $values = array_map('strval', is_array($value) ? $value : ($value === null || $value === '' ? [] : [$value]));
        if ($w['in'] !== null) {
            return (bool) array_intersect($values, $w['in']);
        }

        return ! array_intersect($values, $w['not'] ?? []) && $values !== [];
    }

    /** Does any item of this checklist carry the deviation answer? */
    public function isFlagged(array $checklistField, array $data): bool
    {
        $answers = (array) ($data[$checklistField['key']] ?? []);

        return in_array(self::DEVIATION, $answers, true);
    }

    /** Is a field required for these answers (always, or because a checklist has a deviation)? */
    public function isRequired(array $field, array $data): bool
    {
        if ($field['required']) {
            return true;
        }
        $source = $field['required_when_flagged'] ?? null;
        if ($source === Schema::ANY_CHECKLIST) {
            return $this->hasDeviation($data);
        }

        return $source && ($c = $this->field($source)) && $this->isFlagged($c, $data);
    }

    /** True if any checklist of the form carries a deviation, or a measurement is over its limit, in these answers. */
    public function hasDeviation(array $data): bool
    {
        foreach ($this->fieldsOfType('checklist') as $f) {
            if ($this->isFlagged($f, $data)) {
                return true;
            }
        }
        foreach ($this->fieldsOfType('number') as $f) {
            if ($this->isOverLimit($f, $data)) {
                return true;
            }
        }

        return false;
    }

    /** "limit max 6 °C" for a number field with a limit. */
    public function limitText(array $field): string
    {
        return __('forms.limit_max', ['value' => trim($field['max'].' '.($field['unit'] ?? ''))]);
    }

    /** A number field with a limit whose value is above it (the field has "flag_over" and is asked). */
    public function isOverLimit(array $field, array $data): bool
    {
        if (empty($field['flag_over']) || ($field['max'] ?? null) === null || ! $this->applies($field, $data)) {
            return false;
        }
        $v = $data[$field['key']] ?? null;

        return is_numeric($v) && (float) $v > (float) $field['max'];
    }

    /** The text of one checklist answer value (yes/no/na). */
    public static function checkLabel(?string $value): string
    {
        return $value ? __('forms.check.'.$value) : '—';
    }

    /** The display text of an answer (checklists, photos, signatures and notes are shown by their own views). */
    public function display(array $field, mixed $value): string
    {
        if ($value === null || $value === '' || $value === []) {
            return '';
        }
        $label = function ($v) use ($field) {
            foreach ($field['options'] as $o) {
                if ($o['value'] === (string) $v) {
                    return loc($o['label']);
                }
            }

            return (string) $v;
        };

        return match ($field['type']) {
            'multi' => implode(', ', array_map($label, (array) $value)),
            'choice' => $label($value),
            'date' => local_date($value),
            'datetime' => $this->localDateTime((string) $value),
            'site' => Site::nameFor((string) $value),
            'number' => trim($value.' '.($field['unit'] ?? '')),
            default => is_array($value) ? '' : (string) $value,
        };
    }

    /** "2026-12-10T08:30" (company time) as "10/12/2026 08:30". */
    private function localDateTime(string $value): string
    {
        $t = strtotime($value);

        return $t ? date('d/m/Y H:i', $t) : $value;
    }
}
