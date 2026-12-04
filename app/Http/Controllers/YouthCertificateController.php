<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\CourseCertificate;
use App\Models\EventCertificate;
use App\Services\Certificates\CertificateRenderer;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A member's own course and event certificates: view, print or download as PDF. */
final class YouthCertificateController extends Controller
{
    public function __construct(private readonly CertificateRenderer $renderer) {}

    public function course(Request $request, CourseCertificate $certificate): Response
    {
        abort_unless((int) $certificate->user_id === (int) $request->user()->id, 404);

        $data = $this->renderer->course($certificate);
        $data['actions'] = $this->actions(route('youth.certificates.course', [$certificate, 'download' => 1]));

        return $this->renderer->respond($data, $request->boolean('download'), $certificate->certificate_number);
    }

    public function event(Request $request, EventCertificate $certificate): Response
    {
        abort_unless((int) $certificate->user_id === (int) $request->user()->id, 404);

        $data = $this->renderer->event($certificate);
        $data['actions'] = $this->actions(route('youth.certificates.event', [$certificate, 'download' => 1]));

        return $this->renderer->respond($data, $request->boolean('download'), $certificate->certificate_number);
    }

    /**
     * A certificate opened from the app through a short-lived signed link (the "signed" middleware
     * has already checked the signature and expiry), so no website sign-in is needed.
     */
    public function shared(Request $request, string $kind, int $id): Response
    {
        $certificate = match ($kind) {
            'course' => CourseCertificate::query()->findOrFail($id),
            'event' => EventCertificate::query()->findOrFail($id),
            default => abort(404),
        };
        $data = $kind === 'course' ? $this->renderer->course($certificate) : $this->renderer->event($certificate);

        if (! $request->boolean('download')) {
            $expires = \Illuminate\Support\Carbon::createFromTimestamp((int) $request->query('expires', now()->addMinutes(15)->timestamp));
            $data['actions'] = [['label' => 'Download PDF', 'url' => \Illuminate\Support\Facades\URL::temporarySignedRoute('certificates.shared', $expires, ['kind' => $kind, 'id' => $id, 'download' => 1])]];
        }

        $response = $this->renderer->respond($data, $request->boolean('download'), $certificate->certificate_number);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    /** @return list<array<string, mixed>> */
    private function actions(string $downloadUrl): array
    {
        return [
            ['label' => 'Download PDF', 'url' => $downloadUrl],
            ['label' => 'My certificates', 'url' => route('youth.certificates'), 'secondary' => true],
        ];
    }
}
