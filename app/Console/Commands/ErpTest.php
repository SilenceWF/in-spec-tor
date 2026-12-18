<?php

namespace App\Console\Commands;

use App\Models\Form;
use App\Services\ErpLookup;
use Illuminate\Console\Command;
use RuntimeException;

class ErpTest extends Command
{
    protected $signature = 'erp:test {number? : A document number to look up}';

    protected $description = 'Check the read-only ERP lookup: settings, mapping file and (with a number) one real lookup';

    public function handle(ErpLookup $erp): int
    {
        $this->line('ERP_ENABLED: '.(config('erp.enabled') ? 'yes' : 'no'));
        $this->line('Driver: '.config('erp.driver').'  Host: '.(config('erp.host') ?: '—').'  Database: '.(config('erp.database') ?: '—').'  User: '.(config('erp.username') ?: '—'));
        $file = (string) config('erp.mapping_file');
        $this->line('Mapping file: '.$file.(is_file($file) ? '' : '  (NOT FOUND)'));
        if (! $erp->enabled()) {
            $this->warn('The lookup is not active: set ERP_ENABLED=true, the connection values and create the mapping file (docs/ERP.md).');

            return self::FAILURE;
        }
        try {
            $mapping = $erp->mapping();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info('Mapping is valid: '.count($mapping['map']).' field(s) → '.implode(', ', array_keys($mapping['map'])));

        foreach (array_keys($mapping['lists']) as $name) {
            $values = $erp->list($name);
            $values === [] ? $this->warn("List {$name}: no values (query returned nothing or failed, see storage/logs/laravel.log)") : $this->info("List {$name}: ".count($values).' values, for example: '.implode(', ', array_slice($values, 0, 3)));
        }

        $number = $this->argument('number');
        if (! $number) {
            $this->line('Add a document number to try a real lookup: php artisan erp:test 94532');

            return self::SUCCESS;
        }
        if (! preg_match(ErpLookup::NUMBER, (string) $number)) {
            $this->error('That is not a valid document number (letters, digits and . _ / - only).');

            return self::FAILURE;
        }
        $form = Form::active()->first();
        if (! $form) {
            $this->error('No active form to map the fields onto.');

            return self::FAILURE;
        }
        try {
            $result = $erp->find((string) $number, $form->definition());
        } catch (RuntimeException $e) {
            $this->error($e->getMessage().' See storage/logs/laravel.log for the database error.');

            return self::FAILURE;
        }
        if (! $result['found']) {
            $this->warn('Connected, but no row was found for '.$number.'.');

            return self::SUCCESS;
        }
        $this->info('Found. These values would be filled in:');
        foreach ($result['fields'] as $key => $value) {
            $this->line("  {$key} = {$value}");
        }
        foreach (array_diff(array_keys($mapping['map']), array_keys($result['fields'])) as $missing) {
            $this->warn("  {$missing}: empty in the ERP, or (for a choice) matches none of its options");
        }

        return self::SUCCESS;
    }
}
