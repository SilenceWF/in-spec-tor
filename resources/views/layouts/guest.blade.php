<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    @include('partials.head')
</head>
<body class="min-h-dvh bg-header">
    <div class="mx-auto flex min-h-dvh max-w-6xl flex-col px-4 py-5 pt-[max(1.25rem,env(safe-area-inset-top))] sm:px-6">
        <div class="flex items-center justify-between gap-3 text-white">
            @include('partials.logo')
            <div class="flex items-center gap-2">@include('partials.theme-toggle')@include('partials.locale')</div>
        </div>
        <main class="flex flex-1 items-center py-10">
            <div class="w-full">@yield('content')</div>
        </main>
    </div>
</body>
</html>
