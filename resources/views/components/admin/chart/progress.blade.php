@props([
    'title',
    'subtitle' => null,
    'rows' => [],   // list of ['label' => 'Course', 'total' => 10, 'segments' => ['not_started' => 2, 'in_progress' => 5, 'completed' => 3]]
    'empty' => 'No one has enrolled yet.',
    'open' => false,
])
@php
    $rows = collect($rows)->values();
    // Ordered stages on one blue ramp, light to dark (validated ordinal ramp).
    $stages = [
        'not_started' => ['label' => 'Not started', 'color' => '#84b9f3'],
        'in_progress' => ['label' => 'In progress', 'color' => '#2370cd'],
        'completed' => ['label' => 'Completed', 'color' => '#0e3d7e'],
    ];
    $chartId = 'chart-'.\Illuminate\Support\Str::random(6);
    $sum = fn (string $key) => (int) $rows->sum(fn ($row) => $row['segments'][$key] ?? 0);
    $enrolled = (int) $rows->sum('total');
    $completionRate = $enrolled > 0 ? round($sum('completed') / $enrolled * 100) : 0;
@endphp
<figure {{ $attributes->merge(['class' => 'viz-card card']) }} aria-labelledby="{{ $chartId }}-title">
    <figcaption class="viz-head">
        <div>
            <h3 id="{{ $chartId }}-title">{{ $title }}</h3>
            @if($subtitle)<p>{{ $subtitle }}</p>@endif
        </div>
        @if($enrolled > 0)<strong class="viz-total" title="Share of these enrolments that are completed">{{ $completionRate }}% completed</strong>@endif
    </figcaption>

    @if($rows->isEmpty())
        <p class="viz-empty">{{ $empty }}</p>
    @else
        <ul class="viz-legend" aria-label="Legend">
            @foreach($stages as $key => $stage)
                <li><i style="background: {{ $stage['color'] }}" aria-hidden="true"></i>{{ $stage['label'] }} <span>{{ number_format($sum($key)) }}</span></li>
            @endforeach
        </ul>
        <div class="viz-stack-list">
            @foreach($rows as $row)
                <div class="viz-stack-row">
                    <span class="viz-stack-label" title="{{ $row['label'] }}">{{ $row['label'] }}</span>
                    <div class="viz-stack" role="img" aria-label="{{ $row['label'] }}: {{ collect($stages)->map(fn ($s, $k) => $s['label'].' '.($row['segments'][$k] ?? 0))->join(', ') }}">
                        @foreach($stages as $key => $stage)
                            @php $value = (int) ($row['segments'][$key] ?? 0); @endphp
                            @if($value > 0)
                                <span class="viz-seg" tabindex="0" style="flex-grow: {{ $value }}; background: {{ $stage['color'] }}" aria-label="{{ $row['label'] }}, {{ $stage['label'] }}: {{ $value }}">
                                    <span class="viz-tip" role="tooltip"><strong>{{ number_format($value) }} {{ \Illuminate\Support\Str::plural('learner', $value) }}</strong>{{ $stage['label'] }} · {{ round($value / max(1, $row['total']) * 100) }}%</span>
                                </span>
                            @endif
                        @endforeach
                    </div>
                    <span class="viz-stack-total">{{ number_format($row['total']) }}</span>
                </div>
            @endforeach
        </div>
    @endif

    @if($rows->isNotEmpty())
    <details class="viz-table" @if($open) open @endif>
        <summary>View as table</summary>
        <div class="viz-table-wrap"><table>
            <thead><tr><th scope="col">Course</th>@foreach($stages as $stage)<th scope="col" class="num">{{ $stage['label'] }}</th>@endforeach<th scope="col" class="num">Enrolled</th><th scope="col" class="num">Completed %</th></tr></thead>
            <tbody>@foreach($rows as $row)<tr><td>{{ $row['label'] }}</td>@foreach($stages as $key => $stage)<td class="num">{{ number_format($row['segments'][$key] ?? 0) }}</td>@endforeach<td class="num">{{ number_format($row['total']) }}</td><td class="num">{{ $row['total'] > 0 ? round(($row['segments']['completed'] ?? 0) / $row['total'] * 100) : 0 }}%</td></tr>@endforeach</tbody>
            <tfoot><tr><td>Total</td>@foreach($stages as $key => $stage)<td class="num">{{ number_format($sum($key)) }}</td>@endforeach<td class="num">{{ number_format($enrolled) }}</td><td class="num">{{ $completionRate }}%</td></tr></tfoot>
        </table></div>
    </details>
    @endif
</figure>
@once
    @include('components.admin.chart._styles')
@endonce
