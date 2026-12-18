@extends('layouts.app', ['title' => __('admin.nav.suggestions')])

@section('content')
@include('admin._nav')
<div>
    <h1 class="text-3xl sm:text-4xl">{{ __('admin.suggestions.title') }}</h1>
    <p class="mt-2 max-w-3xl text-muted">{{ __('admin.suggestions.lead') }}</p>
</div>
@forelse ($rows as $list => $items)
    <section class="mt-6">
        <h2 class="eyebrow mb-2">{{ $list }} · {{ $items->count() }}</h2>
        <div class="card divide-y divide-line !p-0">
            @foreach ($items as $row)
                <div class="flex items-center gap-3 px-4 py-2.5">
                    <span class="flex-1 font-bold">{{ $row->value }}</span>
                    <span class="hidden text-sm text-muted sm:inline">{{ $row->createdBy?->name ?? '—' }} · {{ local_dt($row->created_at) }}</span>
                    <form method="POST" action="{{ route('admin.suggestions.destroy', $row) }}" onsubmit="return confirm(@js(__('admin.suggestions.confirm', ['value' => $row->value])))">@csrf @method('DELETE')
                        <button class="icon-btn hover:!text-bad" aria-label="{{ __('admin.suggestions.remove') }}">{!! icon_svg('trash-2', 'size-4') !!}</button></form>
                </div>
            @endforeach
        </div>
    </section>
@empty
    <p class="card mt-6 text-muted">{{ __('admin.suggestions.none') }}</p>
@endforelse
@endsection
