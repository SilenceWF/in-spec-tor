@if (count(ui_locales()) > 1)
    <form method="POST" action="{{ route('locale') }}" @class(['flex items-center rounded-xl p-1 text-xs font-bold', 'bg-white/10' => ($light ?? true), 'bg-soft' => ! ($light ?? true)])>
        @csrf
        @foreach (ui_locales() as $l)
            <button name="locale" value="{{ $l }}" @class(['min-h-9 min-w-9 rounded-lg px-2 uppercase', 'bg-white text-[#1d1520]' => app()->getLocale() === $l, 'opacity-70 hover:opacity-100' => app()->getLocale() !== $l])
                aria-label="{{ $l === 'el' ? 'Ελληνικά' : 'English' }}">{{ $l }}</button>
        @endforeach
    </form>
@endif
