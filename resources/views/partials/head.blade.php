<meta charset="utf-8">
{{-- viewport-fit=cover lets the layout use the whole phone screen; safe-area insets keep it clear of notches. --}}
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="{{ \App\Packs\PackLoader::normaliseColors((array) setting('branding.colors', []))['light']['header'] ?? '#3a1838' }}">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="{{ setting('company.name', config('app.product')) }}">
<link rel="manifest" href="{{ route('pwa.manifest') }}">
<link rel="apple-touch-icon" href="{{ route('pwa.icon', 192) }}">
<title>{{ isset($title) ? $title.' · ' : '' }}{{ setting('company.name', config('app.product')) }}</title>
@include('partials.theme-boot')
@if ($favicon = app(\App\Support\Favicon::class)->urlOrLogo())<link rel="icon" href="{{ $favicon }}">@endif
@vite(['resources/css/app.css', 'resources/js/app.js'])
@include('partials.brand')
<script>
    window.__i18n = @json(['saved' => __('ui.saved'), 'error' => __('ui.not_saved')]);
    // Offline support is only the app shell (see /sw.js). It needs HTTPS (or localhost).
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () { navigator.serviceWorker.register(@json(route('pwa.worker', [], false)), { scope: '/' }).catch(function () {}); });
    }
</script>
