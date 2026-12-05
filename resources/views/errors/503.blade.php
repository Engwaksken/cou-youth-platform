{{-- Overrides Laravel's own 503 page with the platform's default error page. --}}
@include('errors.default', ['status' => 503])
