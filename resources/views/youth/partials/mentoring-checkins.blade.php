@if($checkins->isNotEmpty())
    <h3 style="margin:16px 0 0;font-size:1rem">Check-ins</h3>
    <ul class="checkins">
        @foreach($checkins as $checkin)
            <li>
                <strong>{{ $checkin->met_on->format('D j M Y') }}</strong> · {{ \App\Models\MentorshipCheckin::MODES[$checkin->mode] ?? ucfirst($checkin->mode) }}
                @if($checkin->notes)<p>{!! nl2br(e($checkin->notes)) !!}</p>@endif
            </li>
        @endforeach
    </ul>
@else
    <p class="muted" style="margin-top:12px">No check-ins logged yet.</p>
@endif
