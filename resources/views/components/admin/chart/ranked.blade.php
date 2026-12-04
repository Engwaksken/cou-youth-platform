@props([
    'title',
    'subtitle' => null,
    'rows' => [],      // list of ['label' => 'Course', 'value' => 12, 'note' => 'optional, e.g. "40% of enrolled"']
    'unit' => '',
    'empty' => 'Nothing to show yet.',
    'labelHeading' => 'Course', // heading of the first table column, e.g. "Diocese"
    'open' => false,
])
@php
    $rows = collect($rows)->values();
    $max = max(1, (float) $rows->max('value'));
    $chartId = 'chart-'.\Illuminate\Support\Str::random(6);
    $format = fn ($v) => number_format((float) $v).($unit !== '' ? ' '.$unit : '');
    $hasNotes = $rows->contains(fn ($row) => ! empty($row['note']));
@endphp
<figure {{ $attributes->merge(['class' => 'viz-card card']) }} aria-labelledby="{{ $chartId }}-title">
    <figcaption class="viz-head">
        <div>
            <h3 id="{{ $chartId }}-title">{{ $title }}</h3>
            @if($subtitle)<p>{{ $subtitle }}</p>@endif
        </div>
        <strong class="viz-total" title="Total">{{ $format($rows->sum('value')) }}</strong>
    </figcaption>

    @if($rows->isEmpty() || $rows->sum('value') <= 0)
        <p class="viz-empty">{{ $empty }}</p>
    @else
        <div class="viz-rank-list">
            @foreach($rows as $row)
                <div class="viz-rank-row" tabindex="0" aria-label="{{ $row['label'] }}: {{ $format($row['value']) }}{{ !empty($row['note']) ? ', '.$row['note'] : '' }}">
                    <span class="viz-stack-label" title="{{ $row['label'] }}">{{ $row['label'] }}</span>
                    <div class="viz-rank-track"><span class="viz-rank-bar" style="width: {{ max(1.5, (float) $row['value'] / $max * 100) }}%"></span></div>
                    <span class="viz-rank-value">{{ number_format((float) $row['value']) }}</span>
                    <span class="viz-tip" role="tooltip"><strong>{{ $format($row['value']) }}</strong>{{ $row['label'] }}@if(!empty($row['note'])) · {{ $row['note'] }}@endif</span>
                </div>
            @endforeach
        </div>
    @endif

    @if($rows->isNotEmpty())
    <details class="viz-table" @if($open) open @endif>
        <summary>View as table</summary>
        <div class="viz-table-wrap"><table>
            <thead><tr><th scope="col">{{ $labelHeading }}</th><th scope="col" class="num">{{ $unit !== '' ? ucfirst($unit) : 'Count' }}</th>@if($hasNotes)<th scope="col">Note</th>@endif</tr></thead>
            <tbody>@foreach($rows as $row)<tr><td>{{ $row['label'] }}</td><td class="num">{{ number_format((float) $row['value']) }}</td>@if($hasNotes)<td>{{ $row['note'] ?? '' }}</td>@endif</tr>@endforeach</tbody>
            <tfoot><tr><td>Total</td><td class="num">{{ number_format((float) $rows->sum('value')) }}</td>@if($hasNotes)<td></td>@endif</tr></tfoot>
        </table></div>
    </details>
    @endif
</figure>
@once
    @include('components.admin.chart._styles')
    <style>
    .viz-rank-list{display:grid;gap:10px}
    .viz-rank-row{position:relative;display:grid;grid-template-columns:minmax(90px,30%) minmax(0,1fr) 44px;gap:10px;align-items:center;outline:none;border-radius:6px}
    .viz-rank-row:hover,.viz-rank-row:focus-visible{background:rgba(37,125,224,.07)}
    .viz-rank-row:focus-visible{box-shadow:0 0 0 2px var(--viz-series,#257de0)}
    .viz-rank-track{height:14px}
    .viz-rank-bar{display:block;height:100%;background:var(--viz-series,#257de0);border-radius:0 4px 4px 0}
    .viz-rank-value{font-size:.78rem;color:var(--viz-ink,#191919);text-align:right;font-variant-numeric:tabular-nums;font-weight:700}
    .viz-rank-row .viz-tip{bottom:calc(100% + 4px)}
    .viz-rank-row:hover .viz-tip,.viz-rank-row:focus-visible .viz-tip{display:flex}
    @media(forced-colors:active){.viz-rank-bar{forced-color-adjust:none;border:1px solid CanvasText}}
    @media(max-width:600px){.viz-rank-row{grid-template-columns:1fr 44px}.viz-rank-row .viz-stack-label{grid-column:1/-1}}
    </style>
@endonce
