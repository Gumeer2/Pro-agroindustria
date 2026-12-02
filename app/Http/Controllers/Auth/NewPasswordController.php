<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class NewPasswordController extends Controller
{
    /**
     * Display the password reset view.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('Auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'status' => session('status'),
        ]);
    }

    /**
     * Handle an incoming new password request using the 6-digit code.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => 'required|email',
            'code' => 'required|digits:6',
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ], [
            'email.required' => 'Ingresa tu correo electrónico.',
            'email.email' => 'Ingresa un correo electrónico válido.',
            'code.required' => 'Ingresa el código de 6 dígitos.',
            'code.digits' => 'El código debe tener exactamente 6 dígitos.',
            'password.required' => 'Ingresa una nueva contraseña.',
            'password.confirmed' => 'La confirmación de contraseña no coincide.',
        ]);

        $email = mb_strtolower(trim($request->input('email')));
        $throttleKey = 'reset-password-code:' . $email . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            throw ValidationException::withMessages([
                'code' => "Demasiados intentos fallidos. Intenta nuevamente en {$seconds} segundos.",
            ]);
        }

        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();
        $resetRecord = $user
            ? DB::table('password_reset_tokens')->where('email', $user->email)->first()
            : null;

        if (!$user || !$resetRecord) {
            RateLimiter::hit($throttleKey, 600);
            throw ValidationException::withMessages([
                'code' => 'El código es inválido o no existe una solicitud activa.',
            ]);
        }

        if ($resetRecord->created_at && Carbon::parse($resetRecord->created_at)->addMinutes(15)->isPast()) {
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            throw ValidationException::withMessages([
                'code' => 'El código ha expirado. Solicita uno nuevo.',
            ]);
        }

        if (!Hash::check($request->input('code'), $resetRecord->token)) {
            RateLimiter::hit($throttleKey, 600);
            throw ValidationException::withMessages([
                'code' => 'El código de 6 dígitos es incorrecto.',
            ]);
        }

        RateLimiter::clear($throttleKey);

        $user->forceFill([
            'password' => Hash::make($request->password),
            'remember_token' => Str::random(60),
            'email_verified_at' => $user->email_verified_at ?? now(),
            'email_verification_code' => null,
            'email_verification_expires_at' => null,
        ])->save();

        DB::table('password_reset_tokens')->where('email', $user->email)->delete();

        event(new PasswordReset($user));

        return redirect()->route('login')->with('status', 'Contraseña actualizada correctamente. Ya puedes iniciar sesión.');
    }
}
