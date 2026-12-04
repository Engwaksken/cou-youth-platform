<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets the admin tables delete several rows at once through each row's own delete route,
 * so every row still goes through that route's permission checks and rules.
 *
 * The table script sends each delete with an X-Bulk-Delete header. Delete actions answer
 * with "go back" plus a flash message; for these requests that answer becomes JSON
 * ({ok, message}) and the flash is cleared, so it does not show up on the next page.
 */
final class BulkDeleteResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->headers->has('X-Bulk-Delete') || ! $response instanceof RedirectResponse || ! $request->hasSession()) {
            return $response;
        }

        $session = $request->session();
        $errors = $session->get('errors');
        $error = $errors instanceof ViewErrorBag && $errors->any() ? $errors->first() : $session->get('error');
        $success = $session->get('success');

        $session->forget(['success', 'error', 'errors', '_old_input']);

        if ($error) {
            return new JsonResponse(['ok' => false, 'message' => (string) $error], 422);
        }

        return new JsonResponse(['ok' => true, 'message' => is_string($success) ? $success : null]);
    }
}
