<?php

namespace App\Console\Commands;

use App\Services\ErpLookup;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Setup helper: shows a few rows of the columns you name, so the mapping can be checked against real
 * values. Read-only; names are checked against the database's own column list; the value is bound.
 */
class ErpPeek extends Command
{
    protected $signature = 'erp:peek {table} {--columns= : Comma-separated column names} {--summary= : Instead of rows: the distinct values of this column with how often each occurs} {--where= : A column to filter on} {--value= : Its value} {--limit=3}';

    protected $description = 'Show a few rows of chosen columns of one ERP table (read-only). Pick columns without personal data.';

    public function handle(ErpLookup $erp): int
    {
        $table = (string) $this->argument('table');
        $columns = array_values(array_filter(array_map('trim', explode(',', (string) $this->option('columns')))));
        $where = (string) $this->option('where');
        $summary = (string) $this->option('summary');
        if (! $erp->configured() || (! $columns && $summary === '') || ! ErpLookup::identifier($table) || ($summary !== '' && ! ErpLookup::identifier($summary))) {
            $this->error('Usage: php artisan erp:peek TABLE --columns=Col1,Col2 [--where=Col --value=123] [--limit=3]   or   --summary=Col');

            return self::FAILURE;
        }
        $limit = max(1, min(10, (int) $this->option('limit')));

        try {
            $actual = collect($erp->select('SELECT TABLE_SCHEMA AS s, COLUMN_NAME AS c FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = ?', [$table], true));
            if ($actual->isEmpty()) {
                $this->error("Table {$table} not found (or not visible to this user).");

                return self::FAILURE;
            }
            $schema = $actual->first()['s'];
            $names = $actual->pluck('c')->all();
            $pick = function (string $wanted) use ($names): ?string {
                foreach ($names as $n) {
                    if (strcasecmp($n, $wanted) === 0 && ErpLookup::identifier($n)) {
                        return $n;
                    }
                }

                return null;
            };
            $cols = [];
            foreach ($columns as $c) {
                if (($real = $pick($c)) === null) {
                    $this->error("Column {$c} does not exist in {$table}.");

                    return self::FAILURE;
                }
                $cols[] = '['.$real.']';
            }
            if ($summary !== '') {
                if (($sc = $pick($summary)) === null) {
                    $this->error("Column {$summary} does not exist in {$table}.");

                    return self::FAILURE;
                }
                $sql = 'SELECT TOP 40 ['.$sc.'] AS value, COUNT(*) AS n FROM ['.$schema.'].['.$table.']';
                $groupBy = ' GROUP BY ['.$sc.'] ORDER BY n DESC';
            } else {
                $sql = 'SELECT TOP '.$limit.' '.implode(', ', $cols).' FROM ['.$schema.'].['.$table.']';
                $groupBy = '';
            }
            $bind = [];
            if ($where !== '') {
                if (($w = $pick($where)) === null) {
                    $this->error("Column {$where} does not exist in {$table}.");

                    return self::FAILURE;
                }
                $sql .= ' WHERE ['.$w.'] = ?';
                $bind[] = (string) $this->option('value');
            } elseif ($summary === '') {
                $sql .= ' ORDER BY 1 DESC';
            }
            $sql .= $groupBy;
            $rows = $erp->select($sql, $bind, true);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (! $rows) {
            $this->warn('No rows.');

            return self::SUCCESS;
        }
        $this->table(array_keys($rows[0]), array_map(fn ($r) => array_map(fn ($v) => mb_strimwidth((string) ($v ?? 'NULL'), 0, 50, '…'), $r), $rows));

        return self::SUCCESS;
    }
}
