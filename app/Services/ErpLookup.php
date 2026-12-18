<?php

namespace App\Services;

use App\Forms\Definition;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use Symfony\Component\Yaml\Yaml;
use Throwable;

/**
 * Looks one document number up in the ERP with a single read-only query and maps the columns to
 * form fields. The query comes from a server-side YAML file, the number is always a bound
 * parameter, and the connection should use a database account that can only read.
 */
class ErpLookup
{
    /** A document number as typed on the form: letters (Greek too), digits and a few separators, e.g. ΤΔΑ-Ν25-56217. */
    public const NUMBER = '/^[\p{L}\p{N}][\p{L}\p{N}._\/ -]{0,39}$/u';

    /** How long a dropdown list read from the ERP is reused. */
    public const LIST_TTL = 900;

    /** Words that can never appear in the lookup query (defence in depth: the account is read-only anyway). */
    private const FORBIDDEN = 'insert|update|delete|drop|alter|create|truncate|merge|exec|execute|grant|revoke|call|into|xp_\w+|sp_\w+';

    /** Is there a connection to try (host, user and so on)? Does not need the mapping file. */
    public function configured(): bool
    {
        return config('erp.driver') === 'sqlite' ? filled(config('erp.database')) : filled(config('erp.host')) && filled(config('erp.username'));
    }

    public function enabled(): bool
    {
        return config('erp.enabled') && filled(config('erp.host') ?: config('erp.database')) && is_file((string) config('erp.mapping_file'));
    }

    /**
     * @return array{found: bool, fields: array<string, string>}|null null when the lookup is not set up
     *
     * @throws RuntimeException when the ERP cannot be reached or the mapping file is wrong
     */
    public function find(string $number, Definition $def): ?array
    {
        if (! $this->enabled()) {
            return null;
        }
        $mapping = $this->mapping();
        $row = $this->query($mapping['query'], $number);
        if ($row === null) {
            return ['found' => false, 'fields' => []];
        }
        $row = array_change_key_case($row, CASE_LOWER);

        $fields = [];
        foreach ($mapping['map'] as $fieldKey => $column) {
            $field = $def->field((string) $fieldKey);
            $raw = $row[strtolower((string) $column)] ?? null;
            // The site and the document number come from the form's own document row, never from the ERP.
            if (! $field || in_array($field['type'], ['site', 'document'], true) || $raw === null || trim((string) $raw) === '') {
                continue;
            }
            $value = $this->clean((string) $raw);
            if ($field['type'] === 'choice') {
                $value = $this->option($field, $value);
            }
            if ($value !== null && $value !== '') {
                $fields[(string) $fieldKey] = $value;
            }
        }

        return ['found' => true, 'fields' => $fields];
    }

    /** Read and check the YAML mapping: a single SELECT with :document, and field → column pairs. */
    public function mapping(): array
    {
        $file = (string) config('erp.mapping_file');
        try {
            $yaml = (array) Yaml::parse(File::get($file));
        } catch (Throwable $e) {
            throw new RuntimeException('ERP mapping file cannot be read: '.$e->getMessage());
        }
        $query = trim((string) ($yaml['query'] ?? ''));
        $map = (array) ($yaml['map'] ?? []);
        if ($problem = $this->queryProblem($query)) {
            throw new RuntimeException('ERP query is not allowed: '.$problem);
        }
        if (! $map) {
            throw new RuntimeException('ERP mapping has no "map" entries.');
        }

        $lists = [];
        foreach ((array) ($yaml['lists'] ?? []) as $name => $sql) {
            $sql = trim((string) $sql);
            if (! preg_match('/^[a-z][a-z0-9_]{0,30}$/', (string) $name)) {
                throw new RuntimeException('ERP list name "'.$name.'" is not valid (lowercase letters, digits, _).');
            }
            if ($problem = $this->queryProblem($sql, false)) {
                throw new RuntimeException('ERP list "'.$name.'" is not allowed: '.$problem);
            }
            $lists[(string) $name] = $sql;
        }

        return ['query' => $query, 'map' => $map, 'lists' => $lists];
    }

    /** Is there an ERP list with this name? */
    public function hasList(string $name): bool
    {
        if (! $this->enabled()) {
            return false;
        }
        try {
            return isset($this->mapping()['lists'][$name]);
        } catch (RuntimeException) {
            return false;
        }
    }

    /**
     * The values of a named dropdown list (first column of its query), de-duplicated and sorted.
     * Kept in the cache for a while; an ERP failure gives an empty list and is not cached.
     *
     * @return string[]
     */
    public function list(string $name): array
    {
        if (! $this->hasList($name)) {
            return [];
        }
        $key = 'erp:list:'.$name;
        if (is_array($cached = Cache::get($key))) {
            return $cached;
        }
        try {
            $rows = $this->select($this->mapping()['lists'][$name]);
        } catch (RuntimeException) {
            return [];
        }
        $values = [];
        foreach ($rows as $row) {
            $v = $this->clean((string) (array_values($row)[0] ?? ''));
            if ($v !== '') {
                $values[self::normalise($v)] = $v;
            }
        }
        $values = array_values($values);
        sort($values, SORT_LOCALE_STRING);
        Cache::put($key, $values, self::LIST_TTL);

        return $values;
    }

    /** One spelling for "the same value": no case, accents, spaces or dashes; Greek capitals that look Latin become Latin (plates). */
    public static function normalise(string $value): string
    {
        $v = mb_strtoupper(preg_replace('/[\s.\-_\/]+/u', '', $value) ?? '');
        $v = strtr($v, ['Ά' => 'Α', 'Έ' => 'Ε', 'Ή' => 'Η', 'Ί' => 'Ι', 'Ό' => 'Ο', 'Ύ' => 'Υ', 'Ώ' => 'Ω']);

        return strtr($v, ['Α' => 'A', 'Β' => 'B', 'Ε' => 'E', 'Ζ' => 'Z', 'Η' => 'H', 'Ι' => 'I', 'Κ' => 'K', 'Μ' => 'M', 'Ν' => 'N', 'Ο' => 'O', 'Ρ' => 'P', 'Τ' => 'T', 'Υ' => 'Y', 'Χ' => 'X']);
    }

    /** Why a query may not be used, or null. */
    public function queryProblem(string $query, bool $needsDocument = true): ?string
    {
        $q = rtrim(trim($query), ';');
        if (! preg_match('/^(select|with)\b/i', $q)) {
            return 'it must start with SELECT (or WITH).';
        }
        if (str_contains($q, ';')) {
            return 'only one statement is allowed.';
        }
        if ($needsDocument && ! preg_match('/:document\b/', $q)) {
            return 'it must filter on :document.';
        }
        if (preg_match('/--|\/\*/', $q)) {
            return 'comments are not allowed.';
        }
        if (preg_match('/\b('.self::FORBIDDEN.')\b/i', $q, $m)) {
            return 'the word "'.$m[1].'" is not allowed.';
        }

        return null;
    }

    private function query(string $sql, string $number): ?array
    {
        $rows = $this->select(rtrim(trim($sql), ';'), ['document' => $number]);

        return $rows ? (array) $rows[0] : null;
    }

    /**
     * Run one read query on the ERP connection and return the rows as arrays. Callers pass fixed SQL
     * with bound values only. $detail puts the database's own error message in the exception (for the
     * console commands); the web never gets it.
     *
     * @return array<int, array<string, mixed>>
     */
    public function select(string $sql, array $bindings = [], bool $detail = false): array
    {
        try {
            if (config('erp.driver') === 'dblib') {
                $st = $this->pdo()->prepare($sql);
                $st->execute($bindings);

                return $st->fetchAll(PDO::FETCH_ASSOC);
            }
            $name = 'erp';
            config(['database.connections.'.$name => $this->connection()]);
            DB::purge($name);
            try {
                return array_map(fn ($r) => (array) $r, DB::connection($name)->select($sql, $bindings));
            } finally {
                DB::purge($name);
            }
        } catch (Throwable $e) {
            // The message may contain the host or the query: keep it in the log, not in the answer.
            report($e);
            throw new RuntimeException($detail ? $e->getMessage() : 'ERP lookup failed.');
        }
    }

    /** SQL Server through FreeTDS (pdo_dblib): no Microsoft driver needed on Linux. */
    private function pdo(): PDO
    {
        $c = config('erp');
        $dsn = 'dblib:host='.$c['host'].($c['port'] ? ':'.$c['port'] : '').($c['database'] ? ';dbname='.$c['database'] : '').';charset='.($c['encoding'] ?: 'UTF-8');

        return new PDO($dsn, (string) $c['username'], (string) $c['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => (int) $c['timeout'],
        ]);
    }

    /** A table or column name that is safe to put in a query (letters, digits, underscore). */
    public static function identifier(string $name): bool
    {
        return (bool) preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/', $name);
    }

    private function connection(): array
    {
        $driver = (string) config('erp.driver');
        $c = config('erp');
        $base = ['driver' => $driver, 'database' => $c['database'], 'prefix' => '', 'foreign_key_constraints' => false];
        if ($driver === 'sqlite') {
            return $base;
        }

        return $base + [
            'host' => $c['host'], 'port' => $c['port'] ?: null, 'username' => $c['username'], 'password' => $c['password'],
            'charset' => $driver === 'pgsql' ? 'utf8' : 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'schema' => 'public',
            'options' => $driver === 'sqlsrv' ? [] : [PDO::ATTR_TIMEOUT => (int) $c['timeout']],
            'trust_server_certificate' => true, 'encrypt' => 'yes', 'login_timeout' => (int) $c['timeout'],
        ];
    }

    private function clean(string $value): string
    {
        if ($enc = config('erp.encoding')) {
            $value = mb_convert_encoding($value, 'UTF-8', (string) $enc);
        } elseif (! mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'Windows-1253');
        }

        return Str::limit(trim(preg_replace('/\s+/u', ' ', $value) ?? ''), 255, '');
    }

    /** Lower case without Greek accents or final sigma, so "ΑΠΟΘΗΚΗ" and "Αποθήκη" are the same word. */
    private function norm(string $text): string
    {
        $text = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text) ?? ''));

        return strtr($text, ['ά' => 'α', 'έ' => 'ε', 'ή' => 'η', 'ί' => 'ι', 'ϊ' => 'ι', 'ΐ' => 'ι', 'ό' => 'ο', 'ύ' => 'υ', 'ϋ' => 'υ', 'ΰ' => 'υ', 'ώ' => 'ω', 'ς' => 'σ']);
    }

    /** The option of a choice field that the ERP value stands for (by value or by label in any language), or null. */
    private function option(array $field, string $value): ?string
    {
        $needle = $this->norm($value);
        foreach ($field['options'] as $o) {
            $names = array_merge([$o['value']], array_values((array) $o['label']));
            foreach ($names as $name) {
                if ($this->norm((string) $name) === $needle) {
                    return $o['value'];
                }
            }
        }

        return null;
    }
}
