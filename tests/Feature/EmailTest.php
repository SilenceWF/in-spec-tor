<?php

namespace Tests\Feature;

use App\Mail\TestMail;
use App\Models\User;
use App\Support\Logo;
use App\Support\MailBrand;
use App\Support\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EmailTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
    }

    public function test_the_logo_is_embedded_and_sent_inline_through_graph(): void
    {
        File::ensureDirectoryExists(Logo::dir());
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
        File::put(Logo::dir().'/logo-test.png', $png);
        $settings = app(Settings::class);
        $settings->set('branding', array_merge((array) $settings->get('branding', []), ['logo' => 'logo-test.png']));
        $settings->flush();

        config(['mail.default' => 'graph', 'mail.from.address' => 'inspections@helios-foods.example',
            'services.microsoft.client_id' => 'id', 'services.microsoft.client_secret' => 's', 'services.microsoft.tenant' => 't']);
        Cache::flush();
        Mail::purge('graph');
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok']),
            'graph.microsoft.com/*' => Http::response([], 202),
        ]);

        Mail::to('someone@example.com')->send(new TestMail($this->person('admin'), 'inspections@helios-foods.example'));

        Http::assertSent(function (Request $r) {
            if (! str_contains($r->url(), 'sendMail')) {
                return false;
            }
            $att = $r['message']['attachments'][0] ?? [];

            return ($att['isInline'] ?? false) === true
                && str_contains($r['message']['body']['content'], 'cid:'.$att['contentId'])
                && str_starts_with($r['message']['subject'], 'Δοκιμαστικό email');
        });
        File::delete(Logo::dir().'/logo-test.png');
    }

    public function test_an_svg_logo_falls_back_to_the_company_name(): void
    {
        $settings = app(Settings::class);
        $settings->set('branding', array_merge((array) $settings->get('branding', []), ['logo' => 'logo.svg']));
        $settings->flush();

        $this->assertNull(app(MailBrand::class)->logoPath());
        $html = (new TestMail($this->person('admin'), 'x@example.com'))->render();
        $this->assertStringContainsString('Helios Foods', $html);
        $this->assertStringNotContainsString('cid:', $html);
    }

    public function test_user_without_a_language_uses_the_company_default(): void
    {
        $user = new User(['locale' => null]);
        $this->assertSame((string) setting('default_locale'), $user->preferredLocale());
    }
}
