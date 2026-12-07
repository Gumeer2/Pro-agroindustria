<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ConnectedDevice;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ConnectedDeviceController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $onlineCutoff = now()->subMinutes(5);

        $query = ConnectedDevice::with(['user.roles'])
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('ip_address', 'like', "%{$search}%")
                        ->orWhere('os', 'like', "%{$search}%")
                        ->orWhere('browser', 'like', "%{$search}%")
                        ->orWhere('device_type', 'like', "%{$search}%")
                        ->orWhere('last_url', 'like', "%{$search}%")
                        ->orWhereHas('user', function ($uq) use ($search) {
                            $uq->where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%");
                        });
                });
            })
            ->orderByDesc('last_seen_at');

        $devices = $query->paginate(20)->withQueryString();

        $devices->getCollection()->transform(function ($device) use ($onlineCutoff) {
            return [
                'id' => $device->id,
                'device_id' => $device->device_id,
                'ip_address' => $device->ip_address,
                'device_type' => $device->device_type,
                'os' => $device->os,
                'browser' => $device->browser,
                'last_url' => $device->last_url,
                'last_seen_at' => $device->last_seen_at?->format('d/m/Y H:i:s'),
                'last_seen_human' => $device->last_seen_at?->diffForHumans(),
                'is_online' => $device->last_seen_at ? $device->last_seen_at->gte($onlineCutoff) : false,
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
            'online' => ConnectedDevice::where('last_seen_at', '>=', $onlineCutoff)->count(),
            'desktop' => ConnectedDevice::where('device_type', 'Desktop')->count(),
            'mobile' => ConnectedDevice::whereIn('device_type', ['Mobile', 'Tablet'])->count(),
        ];

        return Inertia::render('Admin/Devices/Index', [
            'devices' => $devices,
            'stats' => $stats,
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    public function destroy(ConnectedDevice $device)
    {
        $device->delete();

        return redirect()->back()->with('success', 'Registro de dispositivo eliminado.');
    }
}
