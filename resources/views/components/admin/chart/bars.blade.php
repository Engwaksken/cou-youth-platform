@props([
    'title',
    'subtitle' => null,
    'series' => [],       // list of ['label' => 'Jul', 'full_label' => 'July 2026', 'value' => 12]
    'unit' => '',         // e.g. 'UGX' for money, shown in tooltips and the table
    'decimals' => 0,
    'empty' => 'No activity in this period yet.',
    'open' => false,      // show the table without the "View as table" click
])
@php
    $series = collect($series)->values();
    $max = (float) $series->max('value');
    // A round axis top (1, 2, 5 × 10ⁿ) so the gridline labels read cleanly.
    $niceMax = (function (float $value): float {
        if ($value <= 0) return 1;
        $power = 10 ** floor(log10($value));
        foreach ([1, 2, 2.5, 5, 10] as $step) {
            if ($value <= $step * $power) return $step * $power;
        }
        return 10 * $power;
    })($max);
    $format = fn (float $v): string => number_format($v, $decimals).($unit !== '' ? ' '.$unit : '');
    $tick = fn (float $v): string => $v >= 1000000 ? rtrim(rtrim(number_format($v / 1000000, 1), '0'), '.').'M' : ($v >= 1000 ? rtrim(rtrim(number_format($v / 1000, 1), '0'), '.').'k' : number_format($v, $v < 10 && floor($v) != $v ? 1 : 0));
    $chartId = 'chart-'.\Illuminate\Support\Str::random(6);
    $total = (float) $series->sum('value');
@endphp
<figure {{ $attributes->merge(['class' => 'viz-card card']) }} aria-labelledby="{{ $chartId }}-title">
    <figcaption class="viz-head">
        <div>
            <h3 id="{{ $chartId }}-title">{{ $title }}</h3>
            @if($subtitle)<p>{{ $subtitle }}</p>@endif
        </div>
        <strong class="viz-total" title="Total for the period">{{ $format($total) }}</strong>
    </figcaption>

    @if($total <= 0)
        <p class="viz-empty">{{ $empty }}</p>
    @else
        <div class="viz-plot" style="--cols: {{ $series->count() }}" role="img" aria-label="{{ $title }}: {{ $series->map(fn ($p) => $p['label'].' '.$format((float) $p['value']))->join(', ') }}">
            <div class="viz-grid" aria-hidden="true">
                @foreach([1, 0.5, 0] as $fraction)
                    <span style="bottom: {{ $fraction * 100 }}%"><em>{{ $tick($niceMax * $fraction) }}</em></span>
                @endforeach
            </div>
            <div class="viz-bars">
                @foreach($series as $index => $point)
                    @php $height = $niceMax > 0 ? ((float) $point['value'] / $niceMax) * 100 : 0; @endphp
                    <div class="viz-col" tabindex="0" aria-label="{{ ($point['full_label'] ?? $point['label']).': '.$format((float) $point['value']) }}">
                        <span class="viz-bar {{ (float) $point['value'] > 0 ? '' : 'is-zero' }}" style="height: {{ (float) $point['value'] > 0 ? max(1.5, $height) : 0 }}%">
                            @if($index === $series->count() - 1 && (float) $point['value'] > 0)<b class="viz-direct">{{ $tick((float) $point['value']) }}</b>@endif
                        </span>
                        <span class="viz-tip" role="tooltip"><strong>{{ $format((float) $point['value']) }}</strong>{{ $point['full_label'] ?? $point['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>
        <div class="viz-axis" style="--cols: {{ $series->count() }}" aria-hidden="true">
            @foreach($series as $point)<span>{{ $point['label'] }}</span>@endforeach
        </div>
    @endif

    <details class="viz-table" @if($open) open @endif>
        <summary>View as table</summary>
        <div class="viz-table-wrap"><table>
            <thead><tr><th scope="col">Period</th><th scope="col" class="num">{{ $unit !== '' ? 'Amount ('.$unit.')' : 'Count' }}</th></tr></thead>
            <tbody>@foreach($series as $point)<tr><td>{{ $point['full_label'] ?? $point['label'] }}</td><td class="num">{{ number_format((float) $point['value'], $decimals) }}</td></tr>@endforeach</tbody>
            <tfoot><tr><td>Total</td><td class="num">{{ number_format($total, $decimals) }}</td></tr></tfoot>
        </table></div>
    </details>
</figure>
@once
    @include('components.admin.chart._styles')
@endonce
