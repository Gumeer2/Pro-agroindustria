<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\SecurityCodeMail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class EmailVerificationNotificationController extends Controller
{
    /**
     * Send a new 6-digit email verification code.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail() && !$user->needsEmailCodeVerification()) {
            return redirect()->intended(route('dashboard', absolute: false));
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $user->update([
            'email_verification_code' => Hash::make($code),
            'email_verification_expires_at' => now()->addMinutes(30),
        ]);

        try {
            Mail::to($user->email)->send(new SecurityCodeMail($code, 'verification', $user->name));
        } catch (\Throwable $e) {
            return back()->withErrors([
                'code' => 'No se pudo enviar el correo. Verifica la configuración SMTP en .env.',
            ]);
        }

        return back()->with('status', 'verification-code-sent');
    }
}
