<?php

namespace Tests;

use App\Models\Department;
use App\Models\Form;
use App\Models\Submission;
use App\Models\User;
use App\Packs\PackLoader;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /** Install the public demo pack (fictional company) as test data. */
    protected function installDemo(): void
    {
        app(PackLoader::class)->install(base_path('packs/demo'));
        app(Settings::class)->flush();
    }

    protected function person(string $local): User
    {
        return User::where('email', str_contains($local, '@') ? $local : $local.'@helios-foods.example')->firstOrFail();
    }

    protected function department(string $key): Department
    {
        return Department::where('key', $key)->firstOrFail();
    }

    protected function form(): Form
    {
        return Form::where('key', 'loading-inspection')->firstOrFail();
    }

    /** A complete, valid set of answers for the demo loading inspection. */
    protected function answers(array $override = []): array
    {
        $vehicle = array_fill_keys(['c01', 'c02', 'c11'], 'yes');
        $load = array_fill_keys(['c03', 'c04', 'c05', 'c06', 'c07', 'c08', 'c09', 'c10'], 'yes');

        return array_replace([
            'inspected_at' => '2026-03-02T08:30', 'customer' => 'Alpha Retail', 'document' => 'ΤΔΑ-Α01-12345', 'site' => 'Α01',
            'carrier' => 'Trans-Hellas', 'vehicle' => 'ΥΝΑ-1234', 'vehicle_checks' => $vehicle, 'load_checks' => $load, 'deviations' => '',
        ], $override);
    }

    /** What the phone form posts when the inspector presses Submit. */
    protected function payload(array $answers = [], string $action = 'submit'): array
    {
        return ['action' => $action, 'data' => $this->answers($answers), 'signature_data' => ['signature' => self::signature()]];
    }

    /** A submitted inspection made by the given demo person through the real route. */
    protected function submitted(string $who = 'submitter', array $answers = []): Submission
    {
        $this->actingAs($this->person($who))->post('/inspections/new/loading-inspection', $this->payload($answers))->assertSessionHasNoErrors();

        return Submission::latest('id')->firstOrFail();
    }

    public static function signature(): string
    {
        $img = imagecreatetruecolor(40, 20);
        imageline($img, 0, 0, 39, 19, imagecolorallocate($img, 255, 255, 255));
        ob_start();
        imagepng($img);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    protected function enableMail(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'inspections@helios-foods.example']);
        app(Settings::class)->set('mail', ['sending_enabled' => true]);
        app(Settings::class)->flush();
    }
}
