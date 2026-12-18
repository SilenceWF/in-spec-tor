<?php

namespace App\Console\Commands;

use App\Services\ErpLookup;
use Illuminate\Console\Command;
use RuntimeException;

/** Setup helper: connects with the ERP_* values from .env and lists table structure (no business data). */
class ErpDiscover extends Command
{
    protected $signature = 'erp:discover {--tables=ESFIDocumentTrade,ESFITradeAccount,ESGOPerson,ESGOPersonLists : Comma-separated table names}';

    protected $description = 'Connect to the ERP and list the columns, relations and read permission of some tables (structure only, no data)';

    public function handle(ErpLookup $erp): int
    {
        if (! $erp->configured()) {
            $this->error('Set ERP_HOST (or ERP_IP), ERP_USERNAME and ERP_PASSWORD in .env, then run: php artisan config:clear');

            return self::FAILURE;
        }
        $this->line('Driver: '.config('erp.driver').'   Host: '.config('erp.host').(config('erp.port') ? ':'.config('erp.port') : '').'   Database: '.(config('erp.database') ?: '(not set)').'   User: '.config('erp.username'));

        try {
            $who = $erp->select('SELECT DB_NAME() AS db, SUSER_NAME() AS usr, @@VERSION AS ver', [], true)[0] ?? [];
        } catch (RuntimeException $e) {
            $this->error('Could not connect: '.$e->getMessage());
            $this->line('Check: the IP and port are reachable from this server, the user and password, and (dblib) that php-sybase is installed: php -m | grep -i dblib');

            return self::FAILURE;
        }
        $this->info('Connected as '.($who['usr'] ?? '?').' to database '.($who['db'] ?? '?'));
        $this->line('  '.strtok((string) ($who['ver'] ?? ''), "\n"));

        if (! config('erp.database')) {
            $this->newLine();
            $this->warn('ERP_DATABASE is not set. Databases this user can see:');
            foreach ($erp->select('SELECT name FROM sys.databases ORDER BY name', [], true) as $row) {
                $this->line('  '.$row['name']);
            }
            $this->line('Put the right one in .env as ERP_DATABASE=..., run php artisan config:clear and try again.');

            return self::SUCCESS;
        }

        $tables = array_values(array_filter(array_map('trim', explode(',', (string) $this->option('tables')))));
        foreach ($tables as $t) {
            if (! ErpLookup::identifier($t)) {
                $this->error("Not a valid table name: {$t}");

                return self::FAILURE;
            }
        }
        $in = implode(',', array_fill(0, count($tables), '?'));

        try {
            $columns = $erp->select("SELECT TABLE_SCHEMA AS s, TABLE_NAME AS t, ORDINAL_POSITION AS n, COLUMN_NAME AS c, DATA_TYPE AS d, CHARACTER_MAXIMUM_LENGTH AS l, IS_NULLABLE AS nl FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME IN ($in) ORDER BY TABLE_NAME, ORDINAL_POSITION", $tables, true);
            $keys = $erp->select("SELECT OBJECT_NAME(fk.parent_object_id) AS from_table, pc.name AS from_column, OBJECT_NAME(fk.referenced_object_id) AS to_table, rc.name AS to_column FROM sys.foreign_keys fk JOIN sys.foreign_key_columns fkc ON fkc.constraint_object_id = fk.object_id JOIN sys.columns pc ON pc.object_id = fkc.parent_object_id AND pc.column_id = fkc.parent_column_id JOIN sys.columns rc ON rc.object_id = fkc.referenced_object_id AND rc.column_id = fkc.referenced_column_id WHERE OBJECT_NAME(fk.parent_object_id) IN ($in) OR OBJECT_NAME(fk.referenced_object_id) IN ($in) ORDER BY 1, 2", array_merge($tables, $tables), true);
            $perms = $erp->select("SELECT name AS t, HAS_PERMS_BY_NAME(QUOTENAME(SCHEMA_NAME(schema_id)) + '.' + QUOTENAME(name), 'OBJECT', 'SELECT') AS ok FROM sys.objects WHERE name IN ($in)", $tables, true);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('READ PERMISSION');
        foreach ($tables as $t) {
            $row = collect($perms)->firstWhere('t', $t);
            $this->line(sprintf('  %-22s %s', $t, $row === null ? 'NOT FOUND' : ($row['ok'] ? 'can read' : 'CANNOT READ')));
        }

        $this->newLine();
        $this->info('COLUMNS');
        foreach (collect($columns)->groupBy('t') as $table => $cols) {
            $this->line("== {$table} (".$cols->first()['s'].')');
            foreach ($cols as $c) {
                $type = $c['d'].($c['l'] ? '('.($c['l'] == -1 ? 'max' : $c['l']).')' : '');
                $this->line(sprintf('  %3d  %-34s %-18s %s', $c['n'], $c['c'], $type, $c['nl'] === 'YES' ? 'null' : 'not null'));
            }
        }

        $this->newLine();
        $this->info('RELATIONS (foreign keys)');
        if (! $keys) {
            $this->line('  none defined in the database');
        }
        foreach ($keys as $k) {
            $this->line("  {$k['from_table']}.{$k['from_column']}  →  {$k['to_table']}.{$k['to_column']}");
        }

        return self::SUCCESS;
    }
}
