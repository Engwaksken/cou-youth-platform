<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademyCertification;
use App\Models\CertificateDesign;
use App\Models\CourseCertificate;
use App\Models\EventCertificate;
use App\Models\User;
use App\Services\Branding\BrandingService;
use App\Services\Certificates\CertificateArtwork;
use App\Services\Certificates\CertificateRenderer;
use App\Services\Certificates\CertificateTemplates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin > Certificate Templates: the wording, signatures and colours on issued certificates,
 * the people asked to sign them, and uploaded designs that can be switched on per type.
 */
final class CertificateTemplateController extends Controller
{
    public function __construct(
        private readonly CertificateTemplates $templates,
        private readonly CertificateArtwork $artwork,
    ) {}

    public function index(Request $request): View
    {
        // The Uploaded designs tab (type=designs) lists the designs of every type and opens
        // first. Before the designs table exists there is nothing to show, so Course opens.
        $ready = $this->ready();
        $requested = (string) $request->query('type', '');
        $showDesigns = $requested === 'designs' || ($requested === '' && $ready);
        $type = array_key_exists($requested, CertificateTemplates::TYPES) ? $requested : 'course';
        $designs = $ready
            ? CertificateDesign::query()->when(! $showDesigns, fn ($query) => $query->where('type', $type))->with('uploader:id,name')->latest()->get()
            : collect();

        return view('admin.certificates.templates', [
            'type' => $type,
            'showDesigns' => $showDesigns,
            'types' => CertificateTemplates::TYPES,
            'templates' => collect(CertificateTemplates::TYPES)->map(fn ($label, $key) => $this->templates->get($key))->all(),
            'placeholders' => CertificateTemplates::PLACEHOLDERS,
            'counts' => [
                'course' => CourseCertificate::query()->count(),
                'event' => Schema::hasTable('event_certificates') ? EventCertificate::query()->count() : 0,
                'leadership' => AcademyCertification::query()->whereNotNull('certificate_number')->count(),
            ],
            'ready' => $ready,
            'signers' => $ready ? $this->signerOptions() : collect(),
            'waiting' => $ready ? $this->templates->waitingForSignature($type) : [],
            'designs' => $designs,
            'designCount' => $ready ? CertificateDesign::query()->count() : 0,
        ]);
    }

    public function update(Request $request, string $type): RedirectResponse
    {
        abort_unless(array_key_exists($type, CertificateTemplates::TYPES), 404);

        if ($request->boolean('reset')) {
            foreach (CertificateTemplates::SLOTS as $slot) {
                $this->artwork->delete($this->templates->get($type)["signatory_{$slot}_signature"] ?: null);
            }
            $this->templates->reset($type);

            return redirect()->route('admin.certificate-templates.index', ['type' => $type])
                ->with('success', CertificateTemplates::TYPES[$type].' certificate reset to the standard wording.');
        }

        $before = $this->templates->get($type);
        $data = $this->validated($request);

        foreach (CertificateTemplates::SLOTS as $slot) {
            $field = "signatory_{$slot}_signature";
            $data[$field] = $before[$field] ?? '';
            if ($this->ready() && $request->hasFile("signature_{$slot}")) {
                $this->artwork->delete($data[$field] ?: null);
                $data[$field] = $this->artwork->storeSignature($request->file("signature_{$slot}"));
            } elseif ($request->boolean("remove_signature_{$slot}")) {
                $this->artwork->delete($data[$field] ?: null);
                $data[$field] = '';
            }
        }

        $this->templates->save($type, $data);

        $alreadyAsked = array_map('intval', array_filter([$before['signatory_1_user_id'] ?? null, $before['signatory_2_user_id'] ?? null]));
        $newlyAsked = collect(CertificateTemplates::SLOTS)
            ->map(fn ($slot) => (int) ($data["signatory_{$slot}_user_id"] ?? 0))
            ->filter(fn (int $id) => $id > 0 && ! in_array($id, $alreadyAsked, true))
            ->unique();
        foreach ($newlyAsked as $userId) {
            $this->askToSign(User::query()->find($userId), $type);
        }

        $message = CertificateTemplates::TYPES[$type].' certificate template saved. New and existing certificates now use it.';
        if ($newlyAsked->isNotEmpty()) {
            $message .= ' We emailed the people you asked to sign, so they can add their signature.';
        }

        return redirect()->route('admin.certificate-templates.index', ['type' => $type])->with('success', $message);
    }

    /** The saved template with sample details, or the unsaved form values when posted. */
    public function preview(Request $request, string $type, CertificateRenderer $renderer): Response
    {
        abort_unless(array_key_exists($type, CertificateTemplates::TYPES), 404);

        $template = null;
        $overrides = [];
        if ($request->isMethod('post')) {
            $template = $this->validated($request);
            foreach (CertificateTemplates::SLOTS as $slot) {
                if ($request->hasFile("signature_{$slot}")) {
                    $overrides[$slot] = $this->artwork->fileDataUri($request->file("signature_{$slot}"));
                } elseif ($request->boolean("remove_signature_{$slot}")) {
                    $template["signatory_{$slot}_signature"] = '';
                }
            }
        }

        return $renderer->respond($renderer->preview($type, $template, signatureOverrides: $overrides), false, 'preview');
    }

    public function signature(string $type, int $slot): Response
    {
        abort_unless(array_key_exists($type, CertificateTemplates::TYPES) && in_array($slot, CertificateTemplates::SLOTS, true), 404);

        return $this->artwork->respond($this->templates->get($type)["signatory_{$slot}_signature"] ?: null);
    }

    // Uploaded designs

    public function storeDesign(Request $request, string $type): RedirectResponse
    {
        abort_unless(array_key_exists($type, CertificateTemplates::TYPES) && $this->ready(), 404);

        $data = $request->validate(['design' => CertificateArtwork::designRules()] + $this->designRules(), $this->designMessages());

        $design = CertificateDesign::query()->create([
            'type' => $type,
            'name' => $data['name'],
            'image_path' => $this->artwork->storeDesign($request->file('design')),
            'settings' => $this->designSettings($request),
            'uploaded_by' => $request->user()->id,
        ]);

        if ($request->boolean('activate')) {
            $this->activate($design);
        }

        return $this->backToDesigns($type, $request->boolean('activate')
            ? "Design \"{$design->name}\" uploaded and now used for ".strtolower(CertificateTemplates::TYPES[$type]).' certificates.'
            : "Design \"{$design->name}\" uploaded. Preview it, then choose Activate to start using it.");
    }

    public function updateDesign(Request $request, CertificateDesign $design): RedirectResponse
    {
        $data = $request->validate(['design' => CertificateArtwork::designRules(false)] + $this->designRules(), $this->designMessages());

        $changes = ['name' => $data['name'], 'settings' => $this->designSettings($request)];
        if ($request->hasFile('design')) {
            $old = $design->image_path;
            $changes['image_path'] = $this->artwork->storeDesign($request->file('design'));
            $this->artwork->delete($old);
        }
        $design->update($changes);

        return $this->backToDesigns($design->type, "Design \"{$design->name}\" saved.");
    }

    public function activateDesign(CertificateDesign $design): RedirectResponse
    {
        $this->activate($design);

        return $this->backToDesigns($design->type, "Design \"{$design->name}\" is now used for all ".strtolower(CertificateTemplates::TYPES[$design->type] ?? '').' certificates, including ones already issued.');
    }

    public function useStandardDesign(string $type): RedirectResponse
    {
        abort_unless(array_key_exists($type, CertificateTemplates::TYPES) && $this->ready(), 404);

        CertificateDesign::query()->where('type', $type)->update(['is_active' => false]);

        return $this->backToDesigns($type, 'Back to the standard design for '.strtolower(CertificateTemplates::TYPES[$type]).' certificates.');
    }

    public function destroyDesign(CertificateDesign $design): RedirectResponse
    {
        $type = $design->type;
        $this->artwork->delete($design->image_path);
        $design->delete();

        return $this->backToDesigns($type, $design->is_active
            ? "Design \"{$design->name}\" deleted. Certificates use the standard design again."
            : "Design \"{$design->name}\" deleted.");
    }

    public function previewDesign(CertificateDesign $design, CertificateRenderer $renderer): Response
    {
        return $renderer->respond($renderer->preview($design->type, null, $design), false, 'preview');
    }

    public function designImage(CertificateDesign $design): Response
    {
        return $this->artwork->respond($design->image_path);
    }

    private function activate(CertificateDesign $design): void
    {
        DB::transaction(function () use ($design): void {
            CertificateDesign::query()->where('type', $design->type)->whereKeyNot($design->id)->update(['is_active' => false]);
            $design->update(['is_active' => true]);
        });
    }

    private function backToDesigns(string $type, string $message): RedirectResponse
    {
        return redirect()->to(route('admin.certificate-templates.index', ['type' => 'designs']).'#designs-'.$type)->with('success', $message);
    }

    /** @return array<string, list<mixed>> */
    private function designRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'content_top' => ['required', 'integer', 'between:5,120'],
            'text_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'show_heading' => ['sometimes', 'boolean'],
            'activate' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    private function designMessages(): array
    {
        return [
            'design.required' => 'Choose the design image to upload.',
            'design.mimes' => 'Upload the design as a PNG or JPG image.',
            'design.max' => 'The design image must be 8 MB or smaller.',
            'design.dimensions' => 'The design image must be at least 1000 × 700 pixels. Export it as A4 landscape, for example 3508 × 2480.',
            'text_color.regex' => 'Choose the text colour as a hex code, like #1f2937.',
        ];
    }

    /** @return array{content_top: int, text_color: string, show_heading: bool} */
    private function designSettings(Request $request): array
    {
        return [
            'content_top' => (int) $request->input('content_top'),
            'text_color' => (string) $request->input('text_color'),
            'show_heading' => $request->boolean('show_heading'),
        ];
    }

    /** Admin users who can be asked to sign. */
    private function signerOptions(): Collection
    {
        return User::query()
            ->whereHas('organisationRoles', fn ($q) => $q->where('is_active', true)->whereIn('role', User::CMS_ROLES))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'signature_path']);
    }

    private function askToSign(?User $user, string $type): void
    {
        if (! $user || ! $user->email) {
            return;
        }

        try {
            $brand = app(BrandingService::class)->data();
            $label = strtolower(CertificateTemplates::TYPES[$type]);
            Mail::send('emails.branded-message', [
                'brand' => $brand,
                'subjectLine' => 'Please add your signature for certificates',
                'heading' => 'Please add your signature',
                'recipientName' => $user->name,
                'messageBody' => "You have been asked to sign {$label} certificates.\n\n"
                    .($user->signature_path
                        ? 'Your saved signature is already being used. You can change it at any time under My profile, Signature.'
                        : 'Sign in to the admin area and open My profile, Signature to draw or upload your signature. Until you do, certificates show your name without a signature.'),
                'actionUrl' => route('admin.profile.signature'),
                'actionLabel' => 'Add my signature',
            ], function ($message) use ($user, $brand): void {
                $message->to($user->email, $user->name)
                    ->subject('Please add your signature for certificates | '.($brand['short_name'] ?? 'COU Youth Platform'));
            });
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Signatures and designs need the 2026_12_08_100000 migration; until then those parts stay hidden. */
    private function ready(): bool
    {
        return Schema::hasTable('certificate_designs') && Schema::hasColumn('users', 'signature_path');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $signerRule = Rule::exists('user_organisation_roles', 'user_id')->where('is_active', true)->whereIn('role', User::CMS_ROLES);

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
            'signatory_1_user_id' => ['nullable', 'integer', $signerRule],
            'signatory_2_user_id' => ['nullable', 'integer', $signerRule, 'different:signatory_1_user_id'],
            'signature_1' => CertificateArtwork::signatureRules(),
            'signature_2' => CertificateArtwork::signatureRules(),
            'remove_signature_1' => ['sometimes', 'boolean'],
            'remove_signature_2' => ['sometimes', 'boolean'],
            'accent_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'border_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'footer' => ['nullable', 'string', 'max:200'],
            'show_logo' => ['sometimes', Rule::in(['0', '1', 0, 1, true, false])],
        ], [
            'accent_color.regex' => 'Choose the main colour as a hex code, like #4b2e83.',
            'border_color.regex' => 'Choose the border colour as a hex code, like #c9a227.',
            'signatory_1_user_id.exists' => 'Choose someone who has admin access to sign.',
            'signatory_2_user_id.exists' => 'Choose someone who has admin access to sign.',
            'signatory_2_user_id.different' => 'Ask two different people to sign.',
            'signature_1.mimes' => 'Upload the signature as a PNG or JPG image.',
            'signature_2.mimes' => 'Upload the signature as a PNG or JPG image.',
            'signature_1.dimensions' => 'The signature image must be at least 120 × 40 pixels.',
            'signature_2.dimensions' => 'The signature image must be at least 120 × 40 pixels.',
        ]);
        $data['show_logo'] = $request->boolean('show_logo');
        unset($data['signature_1'], $data['signature_2'], $data['remove_signature_1'], $data['remove_signature_2']);

        return $data;
    }
}
