<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademyCertification;
use App\Models\CourseCertificate;
use App\Models\EventCertificate;
use App\Services\Certificates\CertificateRenderer;
use App\Services\Certificates\CertificateTemplates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Admin > Certificate Templates: the wording, signatures and colours on issued certificates. */
final class CertificateTemplateController extends Controller
{
    public function __construct(private readonly CertificateTemplates $templates) {}

    public function index(Request $request): View
    {
        $type = array_key_exists((string) $request->query('type'), CertificateTemplates::TYPES) ? (string) $request->query('type') : 'course';

        return view('admin.certificates.templates', [
            'type' => $type,
            'types' => CertificateTemplates::TYPES,
            'templates' => collect(CertificateTemplates::TYPES)->map(fn ($label, $key) => $this->templates->get($key))->all(),
            'placeholders' => CertificateTemplates::PLACEHOLDERS,
            'counts' => [
                'course' => CourseCertificate::query()->count(),
                'event' => Schema::hasTable('event_certificates') ? EventCertificate::query()->count() : 0,
                'leadership' => AcademyCertification::query()->whereNotNull('certificate_number')->count(),
            ],
        ]);
    }

    public function update(Request $request, string $type): RedirectResponse
    {
        abort_unless(array_key_exists($type, CertificateTemplates::TYPES), 404);

        if ($request->boolean('reset')) {
            $this->templates->reset($type);

            return redirect()->route('admin.certificate-templates.index', ['type' => $type])
                ->with('success', CertificateTemplates::TYPES[$type].' certificate reset to the standard wording.');
        }

        $this->templates->save($type, $this->validated($request));

        return redirect()->route('admin.certificate-templates.index', ['type' => $type])
            ->with('success', CertificateTemplates::TYPES[$type].' certificate template saved. New and existing certificates now use it.');
    }

    /** The saved template with sample details, or the unsaved form values when posted. */
    public function preview(Request $request, string $type, CertificateRenderer $renderer): Response
    {
        abort_unless(array_key_exists($type, CertificateTemplates::TYPES), 404);

        $template = $request->isMethod('post') ? $this->validated($request) : null;

        return $renderer->respond($renderer->preview($type, $template), false, 'preview');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'heading' => ['required', 'string', 'max:80'],
            'organisation' => ['nullable', 'string', 'max:140'],
            'intro' => ['nullable', 'string', 'max:120'],
            'achievement' => ['nullable', 'string', 'max:140'],
            'message' => ['nullable', 'string', 'max:400'],
            'signatory_1_name' => ['nullable', 'string', 'max:100'],
            'signatory_1_title' => ['nullable', 'string', 'max:100'],
            'signatory_2_name' => ['nullable', 'string', 'max:100'],
            'signatory_2_title' => ['nullable', 'string', 'max:100'],
            'accent_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'border_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'footer' => ['nullable', 'string', 'max:200'],
            'show_logo' => ['sometimes', Rule::in(['0', '1', 0, 1, true, false])],
        ], [
            'accent_color.regex' => 'Choose the main colour as a hex code, like #4b2e83.',
            'border_color.regex' => 'Choose the border colour as a hex code, like #c9a227.',
        ]);
        $data['show_logo'] = $request->boolean('show_logo');

        return $data;
    }
}
