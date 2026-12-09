<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ConnectedDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ConnectedDeviceController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $perPage = (int) $request->input('per_page', 10);
        if (!in_array($perPage, [5, 10, 15, 25, 50, 100], true)) {
            $perPage = 10;
        }
        $onlineCutoff = now()->subMinutes(5);

        $query = ConnectedDevice::with(['user.roles'])
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('ip_address', 'like', "%{$search}%")
                        ->orWhere('os', 'like', "%{$search}%")
                        ->orWhere('browser', 'like', "%{$search}%")
                        ->orWhere('device_type', 'like', "%{$search}%")
                        ->orWhere('last_url', 'like', "%{$search}%")
                        ->orWhere('ban_reason', 'like', "%{$search}%")
                        ->orWhereHas('user', function ($uq) use ($search) {
                            $uq->where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%");
                        });
                });
            })
            ->orderByDesc('is_banned')
            ->orderByDesc('last_seen_at');

        $devices = $query->paginate($perPage)->withQueryString();
        $currentDeviceId = $request->cookie('proagro_device_id');

        $devices->getCollection()->transform(function ($device) use ($onlineCutoff, $currentDeviceId) {
            return [
                'id' => $device->id,
                'device_id' => $device->device_id,
                'is_current' => $currentDeviceId && $device->device_id === $currentDeviceId,
                'ip_address' => $device->ip_address,
                'device_type' => $device->device_type,
                'os' => $device->os,
                'browser' => $device->browser,
                'last_url' => $device->last_url,
                'has_session' => !empty($device->session_id),
                'force_logout' => (bool) $device->force_logout,
                'is_banned' => (bool) $device->is_banned,
                'banned_at' => $device->banned_at?->format('d/m/Y H:i'),
                'ban_reason' => $device->ban_reason,
                'last_seen_at' => $device->last_seen_at?->format('d/m/Y H:i:s'),
                'last_seen_human' => $device->last_seen_at?->diffForHumans(),
                'is_online' => !$device->is_banned && $device->last_seen_at
                    ? $device->last_seen_at->gte($onlineCutoff)
                    : false,
                'user' => $device->user ? [
                    'id' => $device->user->id,
                    'name' => $device->user->name,
                    'email' => $device->user->email,
                    'roles' => $device->user->roles->pluck('name'),
                ] : null,
            ];
        });

        $stats = [
            'total' => ConnectedDevice::count(),
            'online' => ConnectedDevice::where('is_banned', false)->where('last_seen_at', '>=', $onlineCutoff)->count(),
            'banned' => ConnectedDevice::where('is_banned', true)->count(),
            'desktop' => ConnectedDevice::where('device_type', 'Desktop')->count(),
            'mobile' => ConnectedDevice::whereIn('device_type', ['Mobile', 'Tablet'])->count(),
        ];

        return Inertia::render('Admin/Devices/Index', [
            'devices' => $devices,
            'stats' => $stats,
            'filters' => [
                'search' => $search,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function killSession(Request $request, ConnectedDevice $device)
    {
        if ($device->device_id === $request->cookie('proagro_device_id')) {
            return redirect()->back()->with('error', 'No puedes cerrar tu propia sesión desde aquí.');
        }

        $this->terminateDeviceSession($device);

        $device->update([
            'force_logout' => true,
            'session_id' => null,
        ]);

        return redirect()->back()->with('success', 'Conexión cerrada. El dispositivo deberá iniciar sesión nuevamente.');
    }

    public function toggleBan(Request $request, ConnectedDevice $device)
    {
        if ($device->device_id === $request->cookie('proagro_device_id')) {
            return redirect()->back()->with('error', 'No puedes vetar tu propio dispositivo actual.');
        }

        $willBan = !$device->is_banned;

        if ($willBan) {
            $reason = trim((string) $request->input('reason', ''));
            $this->terminateDeviceSession($device);

            $device->update([
                'is_banned' => true,
                'banned_at' => now(),
                'ban_reason' => $reason !== '' ? mb_substr($reason, 0, 255) : null,
                'force_logout' => true,
                'session_id' => null,
            ]);

            return redirect()->back()->with('success', 'Dispositivo vetado y conexión terminada.');
        }

        $device->update([
            'is_banned' => false,
            'banned_at' => null,
            'ban_reason' => null,
            'force_logout' => false,
        ]);

        return redirect()->back()->with('success', 'Veto removido. El dispositivo ya puede conectarse nuevamente.');
    }

    public function destroy(ConnectedDevice $device)
    {
        $device->delete();

        return redirect()->back()->with('success', 'Registro de dispositivo eliminado.');
    }

    private function terminateDeviceSession(ConnectedDevice $device): void
    {
        if (empty($device->session_id)) {
            return;
        }

        try {
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))
                    ->where('id', $device->session_id)
                    ->delete();
            } elseif (config('session.driver') === 'file') {
                $path = storage_path('framework/sessions/' . $device->session_id);
                if (is_file($path)) {
                    @unlink($path);
                }
            }
        } catch (\Throwable $e) {
            // Fallback to force_logout flag in middleware
        }
    }
}
