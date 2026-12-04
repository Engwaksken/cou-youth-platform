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

    /** @return list<array<string, mixed>> */
    private function actions(string $downloadUrl): array
    {
        return [
            ['label' => 'Download PDF', 'url' => $downloadUrl],
            ['label' => 'My certificates', 'url' => route('youth.certificates'), 'secondary' => true],
        ];
    }
}
