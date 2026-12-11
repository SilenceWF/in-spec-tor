<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ __('ui.offline.title') }}</title>
    <style>
        body { margin: 0; min-height: 100dvh; display: grid; place-items: center; padding: 1.5rem; box-sizing: border-box;
            font-family: system-ui, 'Segoe UI', sans-serif; background: #faf8f6; color: #1d1520; text-align: center; }
        main { max-width: 22rem; }
        h1 { font-size: 1.5rem; margin: 0 0 .5rem; }
        p { color: #6d6370; line-height: 1.5; }
        button { min-height: 3rem; padding: 0 1.5rem; border: 0; border-radius: .75rem; background: #3a1838; color: #fff; font: inherit; font-weight: 700; }
        @media (prefers-color-scheme: dark) { body { background: #141015; color: #f2ece8; } p { color: #a89fab; } button { background: #f2ece8; color: #141015; } }
    </style>
</head>
<body>
<main>
    <h1>{{ __('ui.offline.title') }}</h1>
    <p>{{ __('ui.offline.lead') }}</p>
    <button type="button" onclick="location.href = '/'">{{ __('ui.offline.retry') }}</button>
</main>
</body>
</html>
