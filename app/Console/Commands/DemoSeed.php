<?php

namespace App\Console\Commands;

use App\Models\Form;
use App\Models\Submission;
use App\Models\User;
use App\Services\Submissions;
use Illuminate\Console\Command;

class DemoSeed extends Command
{
    protected $signature = 'demo:seed {--fresh : Remove earlier demo inspections first}';

    protected $description = 'Create sample loading inspections for the demo pack (needs pack:install packs/demo first)';

    private const CUSTOMERS = ['Alpha Retail', 'Nordic Trade', 'Blue Harbour Ltd', 'Agora Markets', 'Delta Distribution'];

    private const CARRIERS = ['Trans-Hellas', 'Aegean Freight', 'Olympus Logistics', 'Kronos Cargo'];

    public function handle(Submissions $service): int
    {
        $form = Form::where('key', 'loading-inspection')->first();
        $people = User::whereIn('email', ['submitter@helios-foods.example', 'operator@helios-foods.example'])->get();
        $admin = User::where('email', 'admin@helios-foods.example')->first();
        if (! $form || $people->isEmpty() || ! $admin) {
            $this->error('Install the demo pack first: php artisan pack:install packs/demo');

            return self::FAILURE;
        }
        if ($this->option('fresh')) {
            Submission::withTrashed()->where('form_id', $form->id)->whereIn('submitter_id', $people->pluck('id'))->get()
                ->each(fn (Submission $s) => $service->delete($s, $admin));
        }

        $signature = $this->signature();
        $def = $form->definition();
        $vehicleItems = array_column($def->field('vehicle_checks')['items'], 'key');
        $loadItems = array_column($def->field('load_checks')['items'], 'key');
        $made = 0;
        for ($i = 0; $i < 14; $i++) {
            $person = $people[$i % $people->count()];
            $vehicle = array_fill_keys($vehicleItems, 'yes');
            $load = array_fill_keys($loadItems, 'yes');
            $load[$loadItems[2]] = $i % 4 === 0 ? 'na' : 'yes';
            $deviation = $i % 5 === 3;
            if ($deviation) {
                $load[$loadItems[$i % count($loadItems)]] = 'no';
            }
            $input = [
                'inspected_at' => now()->subDays(13 - $i)->setTime(7 + $i % 9, 15 * ($i % 4))->format('Y-m-d\TH:i'),
                'customer' => self::CUSTOMERS[$i % count(self::CUSTOMERS)],
                'document' => ($i % 3 === 0 ? 'ΔΑΠ-Λ01-' : 'ΤΔΑ-Α01-').(24100 + $i * 7),
                'site' => $i % 3 === 0 ? 'Λ01' : 'Α01',
                'carrier' => self::CARRIERS[$i % count(self::CARRIERS)],
                'vehicle' => ['ΥΝΑ-', 'ΙΚΒ-', 'ΖΗΤ-', 'ΒΜΧ-'][$i % 4].(1000 + $i * 37),
                'vehicle_checks' => $vehicle,
                'load_checks' => $load,
                // Most inspections are confirmed in one tap; the ones with a deviation were answered item by item.
                '__methods' => ['vehicle_checks' => 'all', 'load_checks' => $deviation ? 'items' : 'all'],
                'deviations' => $deviation ? 'Affected pallets held in the quarantine bay; QA/QC informed.' : '',
                '__signatures' => ['signature' => $signature],
            ];
            $submission = $service->save(null, $form, $input, $person, $i !== 13);
            $made++;
            if ($i === 2) {
                $service->lock($submission, $admin);
            }
        }
        $this->info("Created {$made} sample inspections (one locked, one draft, a few with deviations).");

        return self::SUCCESS;
    }

    /** A small scribble as a PNG data URL, drawn with GD. */
    private function signature(): string
    {
        $img = imagecreatetruecolor(300, 100);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        $ink = imagecolorallocate($img, 20, 30, 60);
        imagesetthickness($img, 3);
        $prev = [20, 60];
        foreach ([[60, 20], [90, 75], [130, 25], [170, 70], [210, 30], [270, 55]] as $p) {
            imageline($img, $prev[0], $prev[1], $p[0], $p[1], $ink);
            $prev = $p;
        }
        ob_start();
        imagepng($img);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }
}
