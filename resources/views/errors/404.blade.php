{{-- Overrides Laravel's own 404 page with the platform's default error page. --}}
@include('errors.default', ['status' => 404])
