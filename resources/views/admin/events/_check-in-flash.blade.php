@foreach(['checkin_success' => ['ci-good', 'fa-circle-check'], 'checkin_warning' => ['ci-warn', 'fa-triangle-exclamation'], 'checkin_error' => ['ci-bad', 'fa-circle-xmark']] as $key => [$class, $icon])
    @if(session($key))<div class="ci-flash {{ $class }}" role="status"><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ session($key) }}</div>@endif
@endforeach
