<?php

declare(strict_types=1);

namespace App\Services\Certificates;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signature images and uploaded certificate designs. They live on the private disk, never at a
 * public address, and are embedded in the certificate as data URIs (which also works in PDFs).
 */
final class CertificateArtwork
{
    public const DISK = 'local';

    /** Largest drawn signature accepted, in bytes of PNG. */
    private const MAX_DRAWN_BYTES = 600_000;

    /** Images larger than this are not embedded, so one bad file cannot stall every certificate. */
    private const MAX_EMBED_BYTES = 9_000_000;

    /** @return list<string> validation rules for an uploaded signature image */
    public static function signatureRules(): array
    {
        return ['nullable', 'file', 'mimes:png,jpg,jpeg', 'max:2048', 'dimensions:min_width=120,min_height=40,max_width=4000,max_height=2000'];
    }

    /** @return list<string> validation rules for an uploaded design */
    public static function designRules(bool $required = true): array
    {
        return [$required ? 'required' : 'nullable', 'file', 'mimes:png,jpg,jpeg', 'max:8192', 'dimensions:min_width=1000,min_height=700,max_width=8000,max_height=6000'];
    }

    public function storeSignature(UploadedFile $file): string
    {
        return $file->storeAs('certificates/signatures', Str::uuid().'.'.$this->extension($file), self::DISK);
    }

    /** Saves a signature drawn on the page (a PNG data URL from the drawing pad). */
    public function storeDrawnSignature(string $dataUrl, string $field = 'drawn_signature'): string
    {
        $prefix = 'data:image/png;base64,';
        $binary = str_starts_with($dataUrl, $prefix) ? base64_decode(substr($dataUrl, strlen($prefix)), true) : false;
        $size = is_string($binary) ? @getimagesizefromstring($binary) : false;

        if (! is_string($binary) || strlen($binary) > self::MAX_DRAWN_BYTES || ! $size || ($size['mime'] ?? '') !== 'image/png') {
            throw ValidationException::withMessages([$field => 'The drawn signature could not be read. Clear it and draw it again, or upload an image instead.']);
        }

        $path = 'certificates/signatures/'.Str::uuid().'.png';
        Storage::disk(self::DISK)->put($path, $binary);

        return $path;
    }

    public function storeDesign(UploadedFile $file): string
    {
        $size = @getimagesize($file->getRealPath());
        if ($size && $size[0] < $size[1]) {
            throw ValidationException::withMessages(['design' => 'Upload the design in landscape (wider than it is tall), sized for A4.']);
        }

        return $file->storeAs('certificates/designs', Str::uuid().'.'.$this->extension($file), self::DISK);
    }

    public function delete(?string $path): void
    {
        if ($path && str_starts_with($path, 'certificates/')) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    public function dataUri(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        try {
            $disk = Storage::disk(self::DISK);
            if (! $disk->exists($path) || $disk->size($path) > self::MAX_EMBED_BYTES) {
                return null;
            }

            return 'data:'.($disk->mimeType($path) ?: 'image/png').';base64,'.base64_encode((string) $disk->get($path));
        } catch (\Throwable) {
            return null;
        }
    }

    public function fileDataUri(UploadedFile $file): ?string
    {
        $contents = @file_get_contents($file->getRealPath());

        return $contents === false ? null : 'data:'.($file->getMimeType() ?: 'image/png').';base64,'.base64_encode($contents);
    }

    /** Streams a stored image to a signed-in admin (thumbnails on the admin pages). */
    public function respond(?string $path): Response
    {
        abort_unless($path && Storage::disk(self::DISK)->exists($path), 404);

        return Storage::disk(self::DISK)->response($path, null, [
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function extension(UploadedFile $file): string
    {
        return in_array($ext = strtolower($file->guessExtension() ?: 'png'), ['png', 'jpg', 'jpeg'], true) ? $ext : 'png';
    }
}
