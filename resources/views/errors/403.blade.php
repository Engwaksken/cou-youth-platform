{{-- Overrides Laravel's own 403 page with the platform's default error page. --}}
@include('errors.default', ['status' => 403])
