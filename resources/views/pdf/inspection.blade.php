@php($c = \App\Packs\PackLoader::normaliseColors((array) setting('branding.colors', []))['light'])
@php($head = $c['header'] ?? '#3A1838')
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 12mm 12mm 16mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5pt; color: #1d1520; }
    .top { width: 100%; border-collapse: collapse; margin-bottom: 3mm; }
    .top td { vertical-align: top; }
    h1 { font-size: 13pt; margin: 0 0 1mm; }
    .ident { border: 0.3mm solid #444; border-collapse: collapse; width: 100%; margin-bottom: 3mm; }
    .ident td { padding: 2mm 3mm; vertical-align: middle; }
    .ident .title { font-size: 12.5pt; font-weight: bold; }
    .ident .edition { font-size: 8.5pt; margin-top: 1mm; }
    .muted { color: #6d6370; }
    table.grid { width: 100%; border-collapse: collapse; }
    table.grid td, table.grid th { border: 0.25mm solid #444; padding: 1.6mm 2mm; vertical-align: top; }
    table.grid th { background: #f1eef0; font-size: 8pt; }
    .k { font-weight: bold; }
    .c { text-align: center; }
    .box { border: 0.25mm solid #444; padding: 2mm; min-height: 14mm; white-space: pre-line; }
    .mark { font-weight: bold; font-size: 10pt; }
    .no { background: #fde2df; }
    .over { color: #b42318; font-weight: bold; }
    h2 { font-size: 9pt; margin: 4mm 0 1mm; color: {{ $head }}; }
    .note { font-size: 7.5pt; line-height: 1.35; margin-top: 3mm; white-space: pre-line; }
    tr { page-break-inside: avoid; }
    .footer { position: fixed; bottom: -11mm; left: 0; right: 0; font-size: 6.5pt; color: #6d6370; }
    .photos img { height: 32mm; margin: 0 2mm 2mm 0; border: 0.2mm solid #999; }
</style>
</head>
<body>
<div class="footer">{{ setting('company.legal_name', setting('company.name')) }} · {{ $submission->reference }} · #{{ $submission->revision }} · {{ __('ui.submission.generated', ['date' => local_dt(now()), 'name' => auth()->user()->name]) }}</div>

<table class="top"><tr>
    <td>@if ($logo)<img src="{{ $logo }}" style="height: 11mm; float: left; margin-right: 4mm;">@endif<span class="muted">{{ setting('company.legal_name', setting('company.name')) }}</span></td>
    <td style="text-align: right;">@if ($code = $submission->formCode())<strong style="font-size: 17pt; letter-spacing: 0.5pt;">{{ $code }}</strong><br>@endif<strong style="font-size: 12pt;">{{ $submission->reference }}</strong><br>
        @if (($docKey = $def->documentField()) && ! empty($answers[$docKey]))<span class="muted" style="font-size: 7pt;">{{ upper(loc($def->field($docKey)['label'])) }}</span><br><strong style="font-size: 20pt; letter-spacing: 0.5pt;">{{ $answers[$docKey] }}</strong><br>@endif
        <span class="muted">{{ __('ui.submission.statuses.'.$submission->status) }}@if ($submission->has_deviation) · {{ upper(__('ui.submission.deviation')) }}@endif</span></td>
</tr></table>

{{-- The controlled form's identity, as printed on the paper template: "E13-1 | Title" and "Edition: …". --}}
<table class="ident"><tr><td>
    <div class="title">@if ($code){{ $code }}&nbsp;&nbsp;|&nbsp;&nbsp;@endif{{ $def->recordTitle() }}</div>
    @if ($def->recordEdition())<div class="edition">{{ __('ui.submission.edition') }}: {{ $def->recordEdition() }}</div>@endif
</td></tr></table>

@foreach ($def->steps() as $step)
    @php($fields = collect($step['fields']))
    {{-- Short answers laid out as the paper form's header grid, three to a row. --}}
    @php($short = $fields->filter(fn ($f) => in_array($f['type'], ['text', 'number', 'date', 'datetime', 'choice', 'multi', 'user'], true) && $def->applies($f, $answers)))
    @if ($short->isNotEmpty())
        <table class="grid" style="margin-bottom: 3mm">
            @foreach ($short->chunk(3) as $row)
                <tr>@foreach ($row as $f)<td style="width: {{ 100 / 3 }}%"><span class="k">{{ loc($f['label']) }}:</span> {{ $def->display($f, $answers[$f['key']] ?? null) }}@if ($f['type'] === 'number' && $f['max'] !== null) <span class="{{ $def->isOverLimit($f, $answers) ? 'over' : 'muted' }}">({{ $def->limitText($f) }})</span>@endif</td>@endforeach
                    @for ($i = $row->count(); $i < 3; $i++)<td></td>@endfor</tr>
            @endforeach
        </table>
    @endif

    @foreach ($fields as $f)
        @php($k = $f['key'])
        @continue(! $def->applies($f, $answers))
        @if ($f['type'] === 'checklist')
            <table class="grid" style="margin-bottom: 3mm">
                <thead><tr><th style="width: 9mm">A/A</th><th>{{ loc($f['label']) }}</th>@foreach (['yes', 'no', 'na'] as $v)<th style="width: 15mm">{{ __('forms.check.'.$v) }}</th>@endforeach</tr></thead>
                <tbody>
                @foreach ($f['items'] as $n => $item)
                    @php($v = $answers[$k][$item['key']] ?? null)
                    <tr class="{{ $v === 'no' ? 'no' : '' }}"><td class="c">{{ $item['n'] ?? $n + 1 }}</td><td>{{ loc($item['label']) }}</td>
                        @foreach (['yes', 'no', 'na'] as $opt)<td class="c mark">{{ $v === $opt ? 'X' : '' }}</td>@endforeach</tr>
                @endforeach
                </tbody>
            </table>
            @if ($m = ($answers['_meta']['methods'][$k] ?? null))
                <div class="note" style="margin: -2mm 0 3mm">{{ __('ui.submission.method_'.$m) }}@if ($reused = ($answers['_meta']['reused'][$k] ?? null)) · {{ __('ui.submission.reused_from', ['reference' => $reused]) }}@endif</div>
            @endif
        @elseif ($f['type'] === 'textarea')
            <table class="grid" style="margin-bottom: 3mm"><tr><td class="k">{{ loc($f['label']) }}</td></tr><tr><td class="box" style="border: 0; padding: 2mm; border-top: 0.25mm solid #444; min-height: 12mm; white-space: pre-line;">{{ $def->display($f, $answers[$k] ?? null) }}</td></tr></table>
        @elseif ($f['type'] === 'signature')
            <table class="grid" style="margin-top: 3mm"><tr><td class="k" style="width: 40mm">{{ loc($f['label']) }}</td>
                <td style="height: 18mm">@if (isset($signatures[$k]))<img src="{{ $signatures[$k]['uri'] }}" style="height: 15mm">@endif
                @if ($src = ($answers['_meta']['signatures'][$k] ?? null))<br><span class="muted" style="font-size: 6.5pt">{{ __('ui.submission.sig_'.$src) }}</span>@endif</td></tr></table>
        @elseif ($f['type'] === 'note')
            <div class="note">{{ loc($f['hint']) ?: loc($f['label']) }}</div>
        @endif
    @endforeach
@endforeach

@if ($def->recordFooter())<div class="note">{{ $def->recordFooter() }}</div>@endif
<p class="muted" style="font-size: 7pt; margin-top: 4mm">{{ __('ui.submission.submitter') }}: {{ $submission->submitter?->name }} · {{ __('ui.submission.submitted_at') }}: {{ local_dt($submission->submitted_at) }}@if ($submission->isLocked()) · {{ __('ui.submission.locked_banner', ['date' => local_dt($submission->locked_at), 'name' => $submission->lockedBy?->name ?? '—']) }}@endif</p>
</body>
</html>
