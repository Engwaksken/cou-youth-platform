<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\DeleteUserAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AccountDeletionController extends Controller
{
    /** Public page: Google Play requires a web URL explaining how to delete an account. */
    public function show(): View
    {
        return view('public.account-delete');
    }

    public function destroy(Request $request, DeleteUserAccount $deleteAccount): RedirectResponse
    {
        $request->validateWithBag('accountDeletion', [
            'password' => ['required', 'current_password'],
            'confirm' => ['accepted'],
        ], [
            'password.current_password' => 'The password is incorrect.',
            'confirm.accepted' => 'Please confirm that you understand this cannot be undone.',
        ]);

        $user = $request->user();
        Auth::guard('web')->logout();
        $deleteAccount($user);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('success', 'Your account and personal data have been deleted.');
    }
}
