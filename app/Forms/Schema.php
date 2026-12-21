<?php

namespace App\Forms;

/**
 * Checks a form definition (from a pack's forms/*.yaml, an upload or the form builder) and turns
 * it into the normalised shape stored in form_versions. Every problem has a path (for example
 * steps.0.fields.2) so the builder can point at it. See docs/PACK_GUIDE.md → Forms.
 */
class Schema
{
    /** Types that hold an answer typed or chosen by the person. */
    public const INPUT_TYPES = ['text', 'textarea', 'number', 'date', 'datetime', 'choice', 'multi'];

    /** Every type a field can have. */
    public const TYPES = ['text', 'textarea', 'number', 'date', 'datetime', 'choice', 'multi', 'checklist', 'photos', 'signature', 'user', 'note', 'document', 'site'];

    /** "required_when_flagged: *" means: when a deviation is marked in any checklist of the form. */
    public const ANY_CHECKLIST = '*';

    /** @var array<int, array{path: string, message: string}> */
    private array $issues = [];

    private string $where = '';

    private string $locale = 'en';

    /**
     * @param  string  $locale  language of the messages (packs: English; the builder: the admin's)
     * @return array{0: array, 1: string[]} [normalised definition, errors]
     */
    public function normalise(array $d, string $where = 'form', string $locale = 'en'): array
    {
        $this->issues = [];
        $this->where = $where;
        $this->locale = $locale;

        $key = (string) ($d['key'] ?? '');
        if (! preg_match('/^[a-z0-9][a-z0-9_-]{0,39}$/', $key)) {
            $this->error('key', 'key');
        }
        if (blank($this->text($d['name'] ?? null))) {
            $this->error('name', 'name');
        }
        $numbering = (string) ($d['numbering'] ?? strtoupper(substr(preg_replace('/[^a-z0-9]/i', '', $key), 0, 3)).'-{YYYY}-{####}');
        if (! str_contains($numbering, '{#') || ! preg_match('/^[A-Z0-9{}#Y-]+$/', $numbering) || strlen($numbering) > 30) {
            $this->error('numbering', 'numbering');
        }

        $steps = [];
        $fieldKeys = [];
        foreach (array_values((array) ($d['steps'] ?? [])) as $i => $step) {
            $fields = [];
            foreach (array_values((array) ($step['fields'] ?? [])) as $j => $f) {
                $path = "steps.$i.fields.$j";
                $field = $this->field($f, $path, 'step '.($i + 1).' field '.($j + 1));
                if ($field['key'] !== '' && in_array($field['key'], $fieldKeys, true)) {
                    $this->error($path, 'duplicate_field', ['field' => $field['key']]);
                }
                $fieldKeys[] = $field['key'];
                $fields[] = $field + ['_path' => $path];
            }
            if (! $fields) {
                $this->error("steps.$i", 'empty_step', ['n' => $i + 1]);
            }
            $steps[] = ['name' => $this->text($step['name'] ?? null) ?? ['en' => '#'.($i + 1)], 'fields' => $fields];
        }
        if (! $steps) {
            $this->error('steps', 'no_steps');
        }

        // Conditions and links may only refer to fields that exist and come earlier.
        $seen = [];
        foreach ($steps as &$step) {
            foreach ($step['fields'] as &$f) {
                if ($f['when']) {
                    $source = $seen[$f['when']['field']] ?? null;
                    if (! $source) {
                        $this->error($f['_path'], 'when_earlier', ['field' => $f['key'], 'source' => $f['when']['field']]);
                    } elseif (! in_array($source['type'], ['choice', 'multi'], true)) {
                        $this->error($f['_path'], 'when_choice', ['field' => $f['key'], 'source' => $f['when']['field']]);
                    }
                }
                if ($f['required_when_flagged'] && $f['required_when_flagged'] !== self::ANY_CHECKLIST) {
                    $source = $seen[$f['required_when_flagged']] ?? null;
                    if (! $source || $source['type'] !== 'checklist') {
                        $this->error($f['_path'], 'flagged_checklist', ['field' => $f['key'], 'source' => $f['required_when_flagged']]);
                    }
                }
                $seen[$f['key']] = $f;
                unset($f['_path']);
            }
            unset($f);
        }
        unset($step);

        $titleField = (string) ($d['title_field'] ?? '');
        if ($titleField === '') {
            $titleField = (string) (collect($seen)->first(fn ($f) => in_array($f['type'], ['text', 'textarea', 'choice'], true))['key'] ?? '');
        }
        if (! isset($seen[$titleField]) || ! in_array($seen[$titleField]['type'], ['text', 'textarea', 'choice', 'number'], true)) {
            $this->error('title_field', 'title_field');
        }
        $siteField = ($d['site_field'] ?? null) ? (string) $d['site_field'] : null;
        if ($siteField !== null && (! isset($seen[$siteField]) || ! in_array($seen[$siteField]['type'], ['choice', 'text', 'site'], true))) {
            $this->error('site_field', 'site_field');
        }
        foreach ($seen as $f) {
            if ($f['type'] === 'document') {
                if (! $f['prefixes']) {
                    $this->error('steps', 'document_prefixes', ['field' => $f['key']]);
                }
                if (! isset($seen[$f['site_field'] ?? '']) || $seen[$f['site_field']]['type'] !== 'site') {
                    $this->error('steps', 'document_site', ['field' => $f['key']]);
                }
            }
        }
        $documentField = ($d['document_field'] ?? null) ? (string) $d['document_field'] : null;
        if ($documentField !== null && (! isset($seen[$documentField]) || ! in_array($seen[$documentField]['type'], ['text', 'document'], true))) {
            $this->error('document_field', 'document_field');
        }
        $dateField = ($d['date_field'] ?? null) ? (string) $d['date_field'] : (collect($seen)->first(fn ($f) => $f['type'] === 'datetime')['key'] ?? null);
        if ($dateField !== null && (! isset($seen[$dateField]) || ! in_array($seen[$dateField]['type'], ['datetime', 'date'], true))) {
            $this->error('date_field', 'date_field');
        }
        foreach (['signature', 'user', 'document', 'site'] as $single) {
            if (collect($seen)->where('type', $single)->count() > 1) {
                $this->error('steps', 'single_type', ['type' => $single]);
            }
        }

        $color = strtoupper((string) ($d['color'] ?? '#0F766E'));
        if (! preg_match('/^#[0-9A-F]{6}$/', $color)) {
            $this->error('color', 'color');
        }

        return [[
            'key' => $key,
            'name' => $this->text($d['name'] ?? '') ?? [],
            'description' => $this->text($d['description'] ?? null),
            'numbering' => $numbering,
            'title_field' => $titleField,
            'site_field' => $siteField,
            'document_field' => $documentField,
            'date_field' => $dateField,
            'color' => $color,
            // The icon of the form's tile on the home page (a Lucide icon name).
            'icon' => preg_match('/^[a-z][a-z0-9-]{0,29}$/', (string) ($d['icon'] ?? '')) ? (string) $d['icon'] : null,
            'steps' => $steps,
            'record' => [
                'title' => $this->text($d['record']['title'] ?? null),
                // The controlled form's identity, printed under the title of the PDF ("E13-1 | Title", "Edition: …").
                'code' => $this->short($d['record']['code'] ?? null, 20),
                'edition' => $this->short($d['record']['edition'] ?? null, 40),
                'footer' => $this->text($d['record']['footer'] ?? null),
            ],
        ], array_map(fn ($i) => "{$this->where}: {$i['message']}", $this->issues)];
    }

    /** The problems of the last normalise() call, each with the path it belongs to. */
    public function issues(): array
    {
        return $this->issues;
    }

    private function field(mixed $f, string $path, string $at): array
    {
        $f = (array) $f;
        $key = (string) ($f['key'] ?? '');
        if (! preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key)) {
            $this->error($path, 'field_key', ['at' => $at]);
        }
        $type = (string) ($f['type'] ?? 'text');
        if (! in_array($type, self::TYPES, true)) {
            $this->error($path, 'field_type', ['field' => $key, 'type' => $type, 'types' => implode(', ', self::TYPES)]);
        }
        if (blank($this->text($f['label'] ?? null))) {
            $this->error($path, 'field_label', ['field' => $key]);
        }

        $options = [];
        foreach ((array) ($f['options'] ?? []) as $o) {
            $option = is_array($o) && array_key_exists('value', $o)
                ? ['value' => (string) $o['value'], 'label' => $this->text($o['label'] ?? null) ?? $this->text((string) $o['value'])]
                : ['value' => (string) (is_array($o) ? loc($o) : $o), 'label' => $this->text($o)];
            if ($option['value'] === '' || ! $option['label']) {
                $this->error($path, 'option_empty', ['field' => $key]);

                continue;
            }
            if (in_array($option['value'], array_column($options, 'value'), true)) {
                $this->error($path, 'option_duplicate', ['field' => $key, 'value' => $option['value']]);

                continue;
            }
            $options[] = $option;
        }
        if (in_array($type, ['choice', 'multi'], true) && ! $options) {
            $this->error($path, 'options', ['field' => $key, 'type' => $type]);
        }

        $items = [];
        if ($type === 'checklist') {
            foreach ((array) ($f['items'] ?? []) as $n => $item) {
                $item = (array) $item;
                $ikey = (string) ($item['key'] ?? 'c'.str_pad((string) ($n + 1), 2, '0', STR_PAD_LEFT));
                $label = $this->text($item['label'] ?? null);
                if (! preg_match('/^[a-z][a-z0-9_]{0,39}$/', $ikey) || ! $label) {
                    $this->error($path, 'item', ['field' => $key, 'n' => $n + 1]);

                    continue;
                }
                if (in_array($ikey, array_column($items, 'key'), true)) {
                    $this->error($path, 'item_duplicate', ['field' => $key, 'key' => $ikey]);

                    continue;
                }
                // 'n' is the number printed on the paper form (a section may hold items 1, 2 and 11).
                $items[] = ['key' => $ikey, 'label' => $label, 'n' => isset($item['n']) && $item['n'] !== '' ? (string) $item['n'] : null];
            }
            if (! $items) {
                $this->error($path, 'items', ['field' => $key]);
            }
        }

        $when = null;
        if (! empty($f['when'])) {
            $w = (array) $f['when'];
            $in = isset($w['in']) ? array_values(array_map('strval', (array) $w['in'])) : null;
            $not = isset($w['not']) ? array_values(array_map('strval', (array) $w['not'])) : null;
            $when = ['field' => (string) ($w['field'] ?? ''), 'in' => $in, 'not' => $not];
            if (($in === null || $in === []) && ($not === null || $not === [])) {
                $this->error($path, 'when_values', ['field' => $key]);
            }
        }

        // A measurement with a limit (e.g. a temperature): the unit, the highest allowed value and whether going over counts as a deviation.
        $max = null;
        if ($type === 'number' && isset($f['max']) && $f['max'] !== '') {
            $raw = str_replace(',', '.', (string) $f['max']);
            if (is_numeric($raw)) {
                $max = $raw + 0;
            } else {
                $this->error($path, 'number_max', ['field' => $key]);
            }
        }

        $flagged = ! empty($f['required_when_flagged']) ? (string) $f['required_when_flagged'] : null;
        if ($flagged !== null && ! in_array($type, ['text', 'textarea'], true)) {
            $this->error($path, 'flagged_type', ['field' => $key]);
        }

        return [
            'key' => $key, 'type' => $type, 'label' => $this->text($f['label'] ?? null) ?? [$this->locale => $key],
            'hint' => $this->text($f['hint'] ?? null), 'options' => $options, 'items' => $items,
            // A note shows text and an inspector is filled in by the app: neither can be "required" by the person.
            'required' => ! in_array($type, ['note', 'user'], true) && (bool) ($f['required'] ?? false),
            'half' => (bool) ($f['half'] ?? false),
            // A checklist starts with one question ("is everything compliant?") unless the form turns it off.
            'confirm_all' => $type === 'checklist' && (bool) ($f['confirm_all'] ?? true),
            // A text field shown big (the document number).
            'large' => $type === 'text' && (bool) ($f['large'] ?? false),
            // A document number typed as three parts (prefix – site code – number): the prefixes offered, and the site field the row sets.
            'prefixes' => $type === 'document' ? $this->prefixes($f['prefixes'] ?? []) : [],
            'site_field' => $type === 'document' && ! empty($f['site_field']) ? (string) $f['site_field'] : null,
            // A text field with a dropdown of known values (the ERP's list plus values people added); free text stays possible.
            'suggest' => $type === 'text' && preg_match('/^[a-z][a-z0-9_]{0,30}$/', (string) ($f['suggest'] ?? '')) ? (string) $f['suggest'] : null,
            'suggest_new' => $type === 'text' && ! empty($f['suggest']) && (bool) ($f['suggest_new'] ?? false),
            'unit' => $type === 'number' ? $this->short($f['unit'] ?? null, 10) : null,
            'max' => $max,
            'flag_over' => $max !== null && (bool) ($f['flag_over'] ?? false),
            // Copied into the next document of the same vehicle ("Add another document to this vehicle").
            'carry' => in_array($type, ['text', 'choice', 'checklist', 'number', 'multi', 'site'], true) && (bool) ($f['carry'] ?? false),
            'when' => $when, 'required_when_flagged' => $flagged,
        ];
    }

    /** @return string[] upper-case letters and digits, no repeats */
    private function prefixes(mixed $list): array
    {
        $out = [];
        foreach ((array) (is_string($list) ? explode(',', $list) : $list) as $p) {
            $p = mb_strtoupper(trim((string) $p));
            if ($p !== '' && preg_match('/^[\p{L}\p{N}]{1,10}$/u', $p) && ! in_array($p, $out, true)) {
                $out[] = $p;
            }
        }

        return array_slice($out, 0, 8);
    }

    /** A short plain text (a form code, an edition, a unit), or null. */
    private function short(mixed $v, int $max): ?string
    {
        $v = is_array($v) ? (string) (reset($v) ?: '') : (string) $v;
        $v = trim(preg_replace('/\s+/u', ' ', $v));

        return $v === '' ? null : mb_substr($v, 0, $max);
    }

    /** Translatable text as a locale map without empty languages (or null). */
    private function text(mixed $v): ?array
    {
        if (is_array($v)) {
            $v = array_filter(array_map(fn ($s) => trim((string) $s), $v), fn ($s) => $s !== '');

            return $v ?: null;
        }
        $v = trim((string) $v);

        return $v === '' ? null : [setting('default_locale', 'el') => $v];
    }

    private function error(string $path, string $key, array $params = []): void
    {
        $this->issues[] = ['path' => $path, 'message' => __('forms.schema.'.$key, $params, $this->locale)];
    }
}
