<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CourseCertificate;
use App\Services\Certificates\CertificateRenderer;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CertificatePdfController extends Controller
{
    /** The member's course certificate as a PDF, drawn from the admins' template. */
    public function show(Request $request, CourseCertificate $certificate, CertificateRenderer $renderer): Response
    {
        abort_unless((int) $certificate->user_id === (int) $request->user()->id, 403);
        abort_unless(class_exists(\Barryvdh\DomPDF\Facade\Pdf::class), 501, 'PDF certificate dependency is not installed.');

        return $renderer->respond($renderer->course($certificate), true, $certificate->certificate_number);
    }
}
