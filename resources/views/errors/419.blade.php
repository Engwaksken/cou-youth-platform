{{-- Overrides Laravel's own 419 page with the platform's default error page. --}}
@include('errors.default', ['status' => 419])
