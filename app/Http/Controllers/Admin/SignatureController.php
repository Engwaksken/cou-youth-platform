<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Certificates\CertificateArtwork;
use App\Services\Certificates\CertificateTemplates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** My profile > Signature: the signed-in admin's own signature, used on certificates they are asked to sign. */
final class SignatureController extends Controller
{
    public function __construct(private readonly CertificateArtwork $artwork, private readonly CertificateTemplates $templates) {}

    public function show(Request $request): View
    {
        $ready = Schema::hasColumn('users', 'signature_path');

        return view('admin.profile.signature', [
            'user' => $request->user(),
            'ready' => $ready,
            'assignments' => $this->templates->assignmentsFor((int) $request->user()->id),
            'hasSignature' => $ready && filled($request->user()->signature_path),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless(Schema::hasColumn('users', 'signature_path'), 404);

        $request->validate([
            'signature' => CertificateArtwork::signatureRules(),
            'drawn_signature' => ['nullable', 'string', 'max:900000'],
            'confirm' => ['accepted'],
        ], [
            'signature.mimes' => 'Upload your signature as a PNG or JPG image.',
            'signature.dimensions' => 'The signature image must be at least 120 × 40 pixels.',
            'confirm.accepted' => 'Tick the box to confirm this is your own signature.',
        ]);

        $path = match (true) {
            $request->hasFile('signature') => $this->artwork->storeSignature($request->file('signature')),
            filled($request->input('drawn_signature')) => $this->artwork->storeDrawnSignature((string) $request->input('drawn_signature')),
            default => null,
        };

        if ($path === null) {
            return back()->withErrors(['signature' => 'Draw your signature in the box, or choose an image to upload.']);
        }

        $user = $request->user();
        $old = $user->signature_path;
        $user->forceFill(['signature_path' => $path])->save();
        $this->artwork->delete($old);

        return back()->with('success', 'Signature saved. It now appears on the certificates you are asked to sign.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        abort_unless(Schema::hasColumn('users', 'signature_path'), 404);

        $user = $request->user();
        $this->artwork->delete($user->signature_path);
        $user->forceFill(['signature_path' => null])->save();

        return back()->with('success', 'Signature removed. Certificates now show your name without it.');
    }

    public function image(Request $request): Response
    {
        abort_unless(Schema::hasColumn('users', 'signature_path'), 404);

        return $this->artwork->respond($request->user()->signature_path);
    }
}
