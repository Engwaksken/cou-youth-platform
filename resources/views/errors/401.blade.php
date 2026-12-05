{{-- Overrides Laravel's own 401 page with the platform's default error page. --}}
@include('errors.default', ['status' => 401])
