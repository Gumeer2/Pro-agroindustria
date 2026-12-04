<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class VerifyEmailController extends Controller
{
    /**
     * Mark the authenticated user's email address as verified (signed link fallback).
     */
    public function __invoke(EmailVerificationRequest $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return $this->redirectAfterVerification($request->user());
        }

        if ($request->user()->markEmailAsVerified()) {
            event(new Verified($request->user()));
        }

        return $this->redirectAfterVerification($request->user());
    }

    /**
     * Verify the authenticated user's email with a 6-digit code.
     */
    public function verifyCode(Request $request): RedirectResponse
    {
        $request->validate([
            'code' => 'required|digits:6',
        ], [
            'code.required' => 'Ingresa el código de 6 dígitos.',
            'code.digits' => 'El código debe tener exactamente 6 dígitos.',
        ]);

        $user = $request->user();
        $throttleKey = 'verify-email-code:' . $user->id;

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            throw ValidationException::withMessages([
                'code' => "Demasiados intentos fallidos. Intenta nuevamente en {$seconds} segundos.",
            ]);
        }

        if (empty($user->email_verification_code)) {
            throw ValidationException::withMessages([
                'code' => 'No hay un código pendiente. Solicita uno nuevo.',
            ]);
        }

        if ($user->email_verification_expires_at && now()->greaterThan($user->email_verification_expires_at)) {
            throw ValidationException::withMessages([
                'code' => 'El código ha expirado. Solicita uno nuevo.',
            ]);
        }

        if (!Hash::check($request->input('code'), $user->email_verification_code)) {
            RateLimiter::hit($throttleKey, 600);
            throw ValidationException::withMessages([
                'code' => 'El código ingresado es incorrecto.',
            ]);
        }

        RateLimiter::clear($throttleKey);

        $user->forceFill([
            'email_verified_at' => now(),
            'email_verification_code' => null,
            'email_verification_expires_at' => null,
        ])->save();

        event(new Verified($user));

        return $this->redirectAfterVerification($user)->with('status', 'Correo verificado correctamente.');
    }

    private function redirectAfterVerification($user): RedirectResponse
    {
        if ($user && $user->hasRole('Clientes') && !$user->hasRole('Admin')) {
            return redirect()->route('clients.index');
        }
        if ($user && ($user->hasRole('Estibadores') || $user->hasRole('Estibador') || $user->hasRole('Encargado de Estibadores')) && !$user->hasRole('Admin')) {
            return redirect()->route('apt.shipment-process');
        }
        return redirect()->intended(route('dashboard', absolute: false) . '?verified=1');
    }
}
