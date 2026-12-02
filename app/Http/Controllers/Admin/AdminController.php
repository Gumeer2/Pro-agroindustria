<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Spatie\Permission\Models\Role;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Validation\Rules;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    public function index(Request $request)
    {
        $query = User::with('roles')->orderBy('created_at', 'desc');

        if ($request->has('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $users = $query->paginate(10)
            ->through(function ($user) {
                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'roles' => $user->roles->pluck('name'),
                    'is_blocked' => (bool) $user->is_blocked,
                    'created_at' => $user->created_at->format('Y-m-d'),
                ];
            });

        return Inertia::render('Admin/Users/Index', [
            'users' => $users->withQueryString(),
            'filters' => [
                'search' => $request->input('search', ''),
            ],
        ]);
    }

    public function create()
    {
        return Inertia::render('Admin/Users/Create', [
            'roles' => Role::all(),
            'clients' => \App\Models\Client::orderBy('business_name')->get(['id', 'business_name', 'rfc', 'address', 'contact_info']),
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'username' => 'required|string|max:255|unique:users',
            'email' => [
                'required',
                'string',
                'email:rfc',
                'max:255',
                'unique:users',
                function ($attribute, $value, $fail) {
                    if ($this->isDisposableEmailDomain($value)) {
                        $fail('No se permiten correos temporales o desechables.');
                    }
                },
            ],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'role' => 'required|exists:roles,name',
        ]);

        $user = null;

        DB::transaction(function () use ($request, &$user) {
            $user = User::create([
                'name' => $request->name,
                'username' => $request->username,
                'email' => $request->email,
                'password' => Hash::make($request->password),
                'status' => 1,
                'email_verified_at' => now(),
                'email_verification_code' => null,
                'email_verification_expires_at' => null,
            ]);

            $user->assignRole($request->role);
        });

        $mailWarning = '';
        if ($user) {
            try {
                \Illuminate\Support\Facades\Mail::to($user->email)
                    ->send(new \App\Mail\SecurityCodeMail(
                        '',
                        'welcome',
                        $user->name,
                        $user->username,
                        $request->password,
                        url('/login')
                    ));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('No se pudo enviar correo de bienvenida a ' . $user->email . ': ' . $e->getMessage());
                $mailWarning = ' (Aviso: revisa la configuración SMTP en .env para enviar sus credenciales por correo).';
            }
        }

        return redirect()->route('admin.users.index')->with('success', 'Usuario creado correctamente. Se enviaron sus credenciales de acceso al correo.' . $mailWarning);
    }

    public function edit(User $user)
    {
        return Inertia::render('Admin/Users/Edit', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'role' => $user->roles->first()?->name
            ],
            'roles' => Role::all(),
            'clients' => \App\Models\Client::orderBy('business_name')->get(['id', 'business_name', 'rfc', 'address', 'contact_info']),
        ]);
    }

    public function update(Request $request, User $user)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            // 'username' => 'required|string|max:255|unique:users,username,' . $user->id, // Allow username updates? Maybe optional
            'email' => [
                'required',
                'string',
                'email:rfc',
                'max:255',
                'unique:users,email,' . $user->id,
                function ($attribute, $value, $fail) {
                    if ($this->isDisposableEmailDomain($value)) {
                        $fail('No se permiten correos temporales o desechables.');
                    }
                },
            ],
            'role' => 'required|exists:roles,name',
        ]);

        $emailChanged = mb_strtolower(trim($request->email)) !== mb_strtolower(trim($user->email));

        DB::transaction(function () use ($request, $user, $emailChanged) {
            $updateData = [
                'name' => $request->name,
                'email' => $request->email,
            ];

            if ($emailChanged) {
                $updateData['email_verified_at'] = now();
                $updateData['email_verification_code'] = null;
                $updateData['email_verification_expires_at'] = null;
            }

            $user->update($updateData);

            $user->syncRoles([$request->role]);

            if ($request->filled('password')) {
                $request->validate([
                    'password' => ['confirmed', Rules\Password::defaults()]
                ]);
                $user->update(['password' => Hash::make($request->password)]);
            }
        });

        if ($emailChanged) {
            try {
                \Illuminate\Support\Facades\Mail::to($user->email)
                    ->send(new \App\Mail\SecurityCodeMail(
                        '',
                        'welcome',
                        $user->name,
                        $user->username,
                        $request->filled('password') ? $request->password : null,
                        url('/login')
                    ));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('No se pudo enviar correo de bienvenida a ' . $user->email . ': ' . $e->getMessage());
            }
        }

        return redirect()->route('admin.users.index')->with('success', 'Usuario actualizado correctamente.');
    }

    private function isDisposableEmailDomain(string $email): bool
    {
        $parts = explode('@', mb_strtolower(trim($email)));
        if (count($parts) !== 2) {
            return false;
        }
        $disposable = [
            'yopmail.com', 'mailinator.com', '10minutemail.com', 'guerrillamail.com',
            'temp-mail.org', 'tempmail.com', 'throwawaymail.com', 'fakeinbox.com',
            'trashmail.com', 'getnada.com', 'dispostable.com', 'sharklasers.com',
        ];
        return in_array($parts[1], $disposable, true);
    }

    public function destroy(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->withErrors(['error' => 'No puedes eliminar tu propio usuario.']);
        }

        $user->delete();

        return redirect()->route('admin.users.index')->with('success', 'Usuario eliminado correctamente.');
    }

    public function toggleBlock(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->withErrors(['error' => 'No puedes bloquear tu propio acceso.']);
        }

        $user->update([
            'is_blocked' => !$user->is_blocked
        ]);

        $status = $user->is_blocked ? 'bloqueado' : 'desbloqueado';
        return redirect()->route('admin.users.index')->with('success', "Usuario {$status} correctamente.");
    }
}
