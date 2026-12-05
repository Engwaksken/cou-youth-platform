{{-- Overrides Laravel's own 500 page with the platform's default error page. --}}
@include('errors.default', ['status' => 500])
