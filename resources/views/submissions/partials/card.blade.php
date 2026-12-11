<a href="{{ $submission->isDraft() && auth()->id() === $submission->submitter_id ? route('submissions.edit', $submission) : route('submissions.show', $submission) }}"
    class="card-click block !p-4 {{ $submission->has_deviation ? 'border-l-4 !border-l-bad' : '' }}">
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="font-mono text-xs font-bold text-muted">{{ $submission->reference }}</p>
            <p class="truncate text-lg font-extrabold">{{ $submission->title ?: '—' }}</p>
        </div>
        @include('submissions.partials.badges', ['submission' => $submission, 'class' => 'justify-end'])
    </div>
    <p class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-sm text-muted">
        <span class="inline-flex items-center gap-1">{!! icon_svg('calendar-clock', 'size-3.5') !!}{{ local_dt($submission->inspected_at ?? $submission->created_at) }}</span>
        @if ($submission->site)<span class="inline-flex items-center gap-1">{!! icon_svg('map-pin', 'size-3.5') !!}{{ $submission->site }}</span>@endif
        @if (auth()->user()->seesAllSubmissions())<span class="inline-flex items-center gap-1">{!! icon_svg('user-round', 'size-3.5') !!}{{ $submission->submitter?->name }}</span>@endif
    </p>
</a>
