@php
    $items = [
        ['admin.dashboard', 'layout-dashboard', 'dashboard', ['admin.dashboard']],
        ['admin.users.index', 'users-round', 'users', ['admin.users.*', 'admin.import*', 'admin.entra.*']],
        ['admin.departments.index', 'network', 'departments', ['admin.departments.*']],
        ['admin.sites.index', 'map-pin', 'sites', ['admin.sites.*']],
        ['admin.forms.index', 'clipboard-list', 'forms', ['admin.forms.*']],
        ['admin.suggestions.index', 'list-plus', 'suggestions', ['admin.suggestions.*']],
        ['admin.finding-categories.index', 'flag', 'finding_categories', ['admin.finding-categories.*']],
        ['admin.audit', 'scroll-text', 'audit', ['admin.audit']],
        ['admin.settings', 'settings', 'settings', ['admin.settings']],
    ];
@endphp
<nav class="mb-6 flex gap-1 overflow-x-auto rounded-2xl bg-soft p-1 text-sm font-bold" aria-label="{{ __('ui.nav.admin') }}">
    @foreach ($items as [$route, $icon, $key, $active])
        @php($on = request()->routeIs(...$active))
        <a href="{{ route($route) }}" @class(['flex min-h-10 flex-none items-center gap-2 rounded-xl px-3', 'bg-surface text-ink shadow-sm' => $on, 'text-muted hover:text-ink' => ! $on])>{!! icon_svg($icon, 'size-4') !!}{{ __('admin.nav.'.$key) }}</a>
    @endforeach
</nav>
