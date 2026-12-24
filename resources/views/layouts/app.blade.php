<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    @include('partials.head')
</head>
<body class="min-h-dvh">
    @php
        $me = auth()->user();
        $newForms = $me->canCreateSubmissions() ? \App\Models\Form::active()->orderBy('id')->get() : collect();
        $firstForm = $newForms->first();
        // [route, params, label, route patterns that mark it active, icon]
        $tabs = [['home', [], __('ui.nav.home'), ['home'], 'house']];
        if ($firstForm) {
            // One form: straight to it. Several: a page to choose from.
            $tabs[] = $newForms->count() > 1
                ? ['submissions.new', [], __('ui.nav.new'), ['submissions.new', 'submissions.create', 'submissions.store'], 'circle-plus']
                : ['submissions.create', [$firstForm], __('ui.nav.new'), ['submissions.create', 'submissions.store'], 'circle-plus'];
        }
        $tabs[] = ['submissions.index', [], $me->seesAllSubmissions() ? __('ui.nav.submissions') : __('ui.nav.mine'), ['submissions.index', 'submissions.show', 'submissions.edit', 'submissions.revision'], 'clipboard-list'];
        if ($me->seesAllSubmissions()) {
            $tabs[] = ['quality.index', [], __('ui.nav.quality'), ['quality.*'], 'chart-column'];
        }
        if ($me->isAdmin()) {
            $tabs[] = ['admin.dashboard', [], __('ui.nav.admin'), ['admin.*'], 'settings'];
        }
    @endphp
    <header class="bg-header pt-[env(safe-area-inset-top)] text-white">
        <div class="mx-auto flex max-w-[1320px] items-center gap-3 px-4 py-2.5 sm:px-6">
            <a href="{{ route('home') }}" class="me-1 flex items-center">@include('partials.logo', ['size' => 'h-9'])</a>

            {{-- Tabs on tablets and desktops; phones get the bottom bar. --}}
            <nav class="ms-4 hidden gap-1 md:flex" aria-label="{{ __('ui.nav.main') }}">
                @foreach ($tabs as [$route, $params, $label, $patterns, $icon])
                    @php($on = request()->routeIs(...$patterns))
                    <a href="{{ route($route, $params) }}" @class(['flex items-center gap-2 rounded-xl px-3.5 py-2 text-[15px] font-bold', 'bg-white/15 text-white' => $on, 'text-white/75 hover:bg-white/10 hover:text-white' => ! $on]) @if ($on) aria-current="page" @endif>
                        {!! icon_svg($icon, 'size-4') !!}{{ $label }}
                    </a>
                @endforeach
            </nav>

            <div class="ms-auto flex items-center gap-1.5">
                <div class="hidden sm:flex sm:items-center sm:gap-1.5">@include('partials.theme-toggle')@include('partials.locale')</div>
                <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                    <button type="button" @click="open = !open" class="flex min-h-11 items-center gap-2 rounded-xl px-1.5 hover:bg-white/10" :aria-expanded="open" aria-label="{{ $me->name }}">
                        <span class="avatar !size-8 !bg-white/90 !text-[#17121a]">{{ $me->initials() }}</span>
                        <span class="hidden max-w-40 truncate text-sm font-bold lg:inline">{{ $me->name }}</span>
                    </button>
                    <div x-show="open" x-cloak x-transition.opacity class="absolute end-0 z-50 mt-2 w-64 rounded-2xl border border-line bg-surface p-2 text-ink shadow-xl">
                        <div class="px-3 py-2">
                            <div class="truncate font-bold">{{ $me->name }}</div>
                            <div class="truncate text-sm text-muted">{{ $me->email }}</div>
                            <div class="mt-1 text-xs font-bold text-muted">{{ __('ui.roles.'.$me->role) }}</div>
                        </div>
                        <div class="flex items-center gap-2 border-y border-line px-3 py-2 sm:hidden">@include('partials.theme-toggle', ['light' => false])@include('partials.locale', ['light' => false])</div>
                        @if ($me->canCreateSubmissions())
                            <a href="{{ route('profile') }}" class="flex min-h-11 w-full items-center gap-2 rounded-xl px-3 font-semibold hover:bg-soft">{!! icon_svg('signature', 'size-4') !!}{{ __('ui.profile.menu') }}</a>
                        @endif
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button class="flex min-h-11 w-full items-center gap-2 rounded-xl px-3 text-start font-semibold hover:bg-soft">{!! icon_svg('log-out', 'size-4') !!}{{ __('ui.nav.logout') }}</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <main class="has-tabbar mx-auto max-w-[1320px] px-4 py-5 sm:px-6 sm:py-8">
        @include('partials.flash')
        @yield('content')
    </main>

    <footer class="has-tabbar mx-auto hidden max-w-[1320px] px-4 pb-10 text-sm text-muted sm:px-6 md:block">
        {{ setting('company.legal_name', setting('company.name')) }}@if (setting('company.frameworks')) · {{ loc(setting('company.frameworks')) }}@endif
    </footer>

    <nav class="tabbar" style="--tabs: {{ count($tabs) }}" aria-label="{{ __('ui.nav.main') }}">
        @foreach ($tabs as [$route, $params, $label, $patterns, $icon])
            @php($on = request()->routeIs(...$patterns))
            <a href="{{ route($route, $params) }}" class="tab" @if ($on) aria-current="page" @endif>{!! icon_svg($icon, 'size-6') !!}<span class="max-w-full truncate">{{ $label }}</span></a>
        @endforeach
    </nav>

    <div x-data="toast" x-show="open" x-cloak x-transition.opacity @toast.window="show($event.detail)" role="status" aria-live="polite"
        class="fixed bottom-24 left-1/2 z-50 w-max max-w-[calc(100vw-2rem)] -translate-x-1/2 rounded-xl bg-header px-4 py-3 text-[15px] text-white shadow-xl md:bottom-6" x-text="text"></div>
    @stack('scripts')
</body>
</html>
