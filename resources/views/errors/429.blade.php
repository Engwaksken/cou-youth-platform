{{-- Overrides Laravel's own 429 page with the platform's default error page. --}}
@include('errors.default', ['status' => 429])
