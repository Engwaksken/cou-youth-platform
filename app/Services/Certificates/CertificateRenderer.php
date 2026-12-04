<?php

declare(strict_types=1);

namespace App\Services\Certificates;

use App\Models\AcademyCertification;
use App\Models\CertificateDesign;
use App\Models\CourseCertificate;
use App\Models\EventCertificate;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/** Draws course, event and leadership certificates from the admins' templates. */
final class CertificateRenderer
{
    public function __construct(private readonly CertificateTemplates $templates, private readonly CertificateArtwork $artwork) {}

    /** @return array<string, mixed> */
    public function course(CourseCertificate $certificate): array
    {
        $certificate->loadMissing(['course:id,title', 'user:id,name']);

        return $this->data('course', [
            'recipient' => $certificate->user?->name ?? 'Member',
            'title' => $certificate->course?->title ?? 'Course',
            'number' => $certificate->certificate_number,
            'date' => $certificate->issued_at ?? $certificate->created_at,
        ]);
    }

    /** @return array<string, mixed> */
    public function event(EventCertificate $certificate): array
    {
        $certificate->loadMissing(['event:id,title,starts_at,ends_at,venue', 'issuer:id,name']);
        $event = $certificate->event;
        $when = $event?->starts_at;
        $range = $when ? $when->format('j F Y') : null;
        if ($when && $event->ends_at && ! $event->ends_at->isSameDay($when)) {
            $range .= ' to '.$event->ends_at->format('j F Y');
        }

        return $this->data('event', [
            'recipient' => $certificate->recipient_name,
            'title' => $event?->title ?? 'Event',
            'details' => [collect([$range, $event?->venue])->filter()->implode(' · ')],
            'number' => $certificate->certificate_number,
            'date' => $certificate->issued_at ?? $certificate->created_at,
            'fallbackSigner' => $certificate->issuer?->name,
        ]);
    }

    /** @return array<string, mixed> */
    public function leadership(AcademyCertification $certification): array
    {
        $certification->loadMissing(['user:id,name', 'signer:id,name', 'track.courses:id,title']);
        $track = $certification->track;

        return $this->data('leadership', [
            'recipient' => $certification->user?->name ?? 'Member',
            'title' => $track?->title ?? 'Leadership track',
            'details' => array_filter([
                $track ? $track->levelLabel().' level' : null,
                $track && $track->courses->isNotEmpty() ? 'Courses: '.$track->courses->pluck('title')->implode(' · ') : null,
            ]),
            'number' => (string) $certification->certificate_number,
            'date' => $certification->signed_off_at ?? $certification->updated_at,
            'fallbackSigner' => $certification->signer?->name,
        ]);
    }

    /**
     * Sample details for the admin preview; $template overrides the saved one.
     *
     * @return array<string, mixed>
     */
    public function preview(string $type, ?array $template = null, ?CertificateDesign $design = null, array $signatureOverrides = [], bool $standardDesign = false): array
    {
        $data = $this->data($type, [
            'recipient' => 'Grace Nakato',
            'title' => match ($type) {
                'event' => 'Diocesan Youth Conference',
                'leadership' => 'Servant Leadership Track',
                default => 'Foundations of Faith',
            },
            'details' => match ($type) {
                'event' => ['12 to 14 August 2026 · Namirembe Cathedral'],
                'leadership' => ['Intermediate level', 'Courses: Servant Leadership · Prayer and Worship · Mission and Evangelism'],
                default => [],
            },
            'number' => 'COU-'.now()->format('Y').'-0001-000001',
            'date' => now(),
            'fallbackSigner' => 'Rev. Samuel Okello',
            'preview' => true,
        ]);

        if ($template !== null) {
            $data['template'] = array_merge($data['template'], $template);
        }
        if ($design !== null || $standardDesign) {
            $data['design'] = $this->design($design);
        }
        $data['signatureOverrides'] = $signatureOverrides;

        return $data;
    }

    /** The certificate page, or a PDF download. */
    public function respond(array $data, bool $download, string $fileName): Response
    {
        if ($download && class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            return \Barryvdh\DomPDF\Facade\Pdf::loadView('certificates._sheet', ['forPdf' => true] + $data)
                ->setPaper('a4', 'landscape')
                // The sheet is sized in mm for A4; at 120 dpi DomPDF fills the page exactly.
                ->setOption('dpi', 120)
                ->download(preg_replace('/[^A-Za-z0-9._-]/', '-', $fileName).'.pdf');
        }

        return response()->view('certificates._sheet', $data);
    }

    /** @return array<string, mixed> */
    private function data(string $type, array $values): array
    {
        return $values + [
            'type' => $type,
            'template' => $this->templates->get($type),
            'templates' => $this->templates,
            // Not 'logo': a global view composer shares $logo as a bare storage path.
            'youthLogo' => $this->templates->logoDataUri(),
            'couLogo' => $this->templates->couLogoDataUri(),
            'design' => $this->design($this->templates->activeDesign($type)),
            'signatureOverrides' => [],
            'details' => [],
            'date' => Carbon::now(),
            'actions' => [],
        ];
    }

    /** @return array{image: string, content_top: int, text_color: string, show_heading: bool}|null */
    private function design(?CertificateDesign $design): ?array
    {
        $image = $design ? $this->artwork->dataUri($design->image_path) : null;

        return $image ? ['image' => $image] + $design->layout() : null;
    }
}
