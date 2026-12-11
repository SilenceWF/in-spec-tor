<?php

namespace App\Http\Controllers;

use App\Packs\PackLoader;
use Illuminate\Http\Response;

/**
 * Makes the app installable on a phone ("Add to Home Screen") and gives it a small offline shell.
 * The service worker never stores inspections: only the built scripts/styles and an offline page.
 */
class PwaController extends Controller
{
    public function manifest()
    {
        $name = (string) setting('company.name', config('app.product'));
        $header = PackLoader::normaliseColors((array) setting('branding.colors', []))['light']['header'] ?? '#3a1838';

        return response()->json([
            'name' => $name.' · '.config('app.product'),
            'short_name' => mb_substr($name, 0, 12),
            'start_url' => route('home', [], false),
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => $header,
            'theme_color' => $header,
            'lang' => app()->getLocale(),
            'icons' => [
                ['src' => route('pwa.icon', 192, false), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any maskable'],
                ['src' => route('pwa.icon', 512, false), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json'])->setPublic()->setMaxAge(3600);
    }

    public function worker(): Response
    {
        $build = public_path('build/manifest.json');
        $version = substr(md5((string) @filemtime($build).config('app.key')), 0, 8);
        $js = <<<JS
const VERSION = 'inspector-$version';
const SHELL = VERSION + '-shell';
const OFFLINE = '/offline';

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(SHELL).then((c) => c.add(new Request(OFFLINE, { cache: 'reload' }))).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) => Promise.all(keys.filter((k) => !k.startsWith(VERSION)).map((k) => caches.delete(k)))).then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== location.origin) return;

    // Pages: always the network (they hold private data). Offline: a friendly page, never a stale record.
    if (req.mode === 'navigate') {
        event.respondWith(fetch(req).catch(() => caches.match(OFFLINE)));
        return;
    }

    // Built scripts, styles and fonts never change under the same name: keep them for offline use.
    if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/brand/')) {
        event.respondWith(
            caches.open(VERSION + '-assets').then(async (cache) => {
                const hit = await cache.match(req);
                if (hit) return hit;
                const res = await fetch(req);
                if (res.ok) cache.put(req, res.clone());
                return res;
            })
        );
    }
});
JS;

        return response($js, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Service-Worker-Allowed' => '/',
            'Cache-Control' => 'no-cache',
        ]);
    }

    public function offline(): Response
    {
        return response()->view('pwa.offline')->setPublic()->setMaxAge(0);
    }

    /** A plain app icon: the company's initial on its header colour (drawn with GD and a bundled font). */
    public function icon(int $size)
    {
        abort_unless(in_array($size, [192, 512], true) && function_exists('imagecreatetruecolor'), 404);
        $hex = ltrim((string) (PackLoader::normaliseColors((array) setting('branding.colors', []))['light']['header'] ?? '#3a1838'), '#');
        $accent = ltrim((string) (PackLoader::normaliseColors((array) setting('branding.colors', []))['light']['primary'] ?? '#f08a24'), '#');
        $img = imagecreatetruecolor($size, $size);
        $bg = imagecolorallocate($img, hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
        $fg = imagecolorallocate($img, hexdec(substr($accent, 0, 2)), hexdec(substr($accent, 2, 2)), hexdec(substr($accent, 4, 2)));
        imagefill($img, 0, 0, $bg);

        $font = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf');
        $letter = mb_strtoupper(mb_substr((string) setting('company.name', config('app.product')), 0, 1)) ?: 'I';
        if (is_file($font) && function_exists('imagettftext')) {
            $pt = $size * 0.42;
            $box = imagettfbbox($pt, 0, $font, $letter);
            $x = (int) (($size - ($box[2] - $box[0])) / 2 - $box[0]);
            $y = (int) (($size - ($box[1] - $box[7])) / 2 - $box[7]);
            imagettftext($img, $pt, 0, $x, $y, $fg, $font, $letter);
        } else {
            imagefilledellipse($img, (int) ($size / 2), (int) ($size / 2), (int) ($size * 0.5), (int) ($size * 0.5), $fg);
        }
        ob_start();
        imagepng($img);
        $png = (string) ob_get_clean();

        return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=86400']);
    }
}
