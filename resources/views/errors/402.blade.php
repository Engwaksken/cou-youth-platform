{{-- Overrides Laravel's own 402 page with the platform's default error page. --}}
@include('errors.default', ['status' => 402])
