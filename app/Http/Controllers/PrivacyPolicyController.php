<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\View\View;

class PrivacyPolicyController extends Controller
{
    public function __invoke(): View
    {
        return view('public.privacy', [
            'supportEmail' => trim((string) config('branding.support_email')),
        ]);
    }
}
