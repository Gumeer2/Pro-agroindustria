<?php

namespace App\Http\Middleware;

use App\Models\ConnectedDevice;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class TrackConnectedDevice
{
    private const COOKIE_NAME = 'proagro_device_id';
    private const THROTTLE_SECONDS = 120;

    public function handle(Request $request, Closure $next): Response
    {
        $deviceId = $request->cookie(self::COOKIE_NAME);
        $isNewCookie = false;

        if (!is_string($deviceId) || strlen($deviceId) < 16) {
            $deviceId = (string) Str::uuid();
            $isNewCookie = true;
        }

        if (!$this->isAssetRequest($request)) {
            $enforcementResponse = $this->enforceSecurity($request, $deviceId);
            if ($enforcementResponse !== null) {
                return $enforcementResponse;
            }
        }

        $response = $next($request);

        if ($isNewCookie) {
            $response->headers->setCookie(
                Cookie::make(self::COOKIE_NAME, $deviceId, 60 * 24 * 365, '/', null, $request->isSecure(), true, false, 'Lax')
            );
        }

        if ($this->shouldTrack($request)) {
            $this->recordDevice($request, $deviceId);
        }

        return $response;
    }

    private function isAssetRequest(Request $request): bool
    {
        return $request->is('up', 'build/*', 'storage/*', 'images/*', 'favicon.ico');
    }

    private function enforceSecurity(Request $request, string $deviceId): ?Response
    {
        try {
            $device = ConnectedDevice::where('device_id', $deviceId)->first();
            if (!$device) {
                return null;
            }

            if ($device->is_banned) {
                $this->invalidateCurrentSession($request);
                $reason = $device->ban_reason ? " Motivo: {$device->ban_reason}" : '';
                $message = "Este dispositivo ha sido vetado por administración.{$reason}";

                if (($request->expectsJson() || $request->ajax()) && !$request->header('X-Inertia')) {
                    return response()->json([
                        'banned' => true,
                        'message' => $message,
                        'redirect' => route('login'),
                    ], 403);
                }

                abort(403, $message);
            }

            if ($device->force_logout) {
                $device->update([
                    'force_logout' => false,
                    'session_id' => null,
                ]);
                $this->invalidateCurrentSession($request);

                if ($request->header('X-Inertia')) {
                    return Inertia::location(route('login'));
                }

                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json([
                        'force_logout' => true,
                        'redirect' => route('login'),
                    ], 401);
                }

                return redirect()->route('login');
            }
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            // Never interrupt user requests if DB/table is unavailable
        }

        return null;
    }

    private function invalidateCurrentSession(Request $request): void
    {
        if (Auth::check()) {
            Auth::logout();
        }

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }

    private function shouldTrack(Request $request): bool
    {
        if ($this->isAssetRequest($request) || $request->is('session/check')) {
            return false;
        }

        $userId = auth()->id();
        $ip = $request->ip();
        $sessionId = $request->hasSession() ? $request->session()->getId() : null;

        if (!$request->hasSession()) {
            return true;
        }

        $lastTrackedAt = (int) $request->session()->get('tracked_device_at', 0);
        $lastUserId = $request->session()->get('tracked_device_user');
        $lastIp = $request->session()->get('tracked_device_ip');
        $lastSessionId = $request->session()->get('tracked_device_session');

        if ($lastUserId !== $userId || $lastIp !== $ip || $lastSessionId !== $sessionId) {
            return true;
        }

        return (time() - $lastTrackedAt) >= self::THROTTLE_SECONDS;
    }

    private function recordDevice(Request $request, string $deviceId): void
    {
        try {
            $userAgent = (string) ($request->userAgent() ?? '');
            $parsed = $this->parseUserAgent($userAgent);
            $userId = auth()->id();
            $ip = $request->ip();
            $sessionId = $request->hasSession() ? $request->session()->getId() : null;

            $existing = ConnectedDevice::where('device_id', $deviceId)->first();

            ConnectedDevice::updateOrCreate(
                ['device_id' => $deviceId],
                [
                    'user_id' => $userId ?? $existing?->user_id,
                    'session_id' => $userId ? $sessionId : null,
                    'ip_address' => $ip,
                    'user_agent' => $userAgent !== '' ? $userAgent : null,
                    'device_type' => $parsed['device_type'],
                    'os' => $parsed['os'],
                    'browser' => $parsed['browser'],
                    'last_url' => mb_substr('/' . ltrim($request->path(), '/'), 0, 255),
                    'last_seen_at' => now(),
                ]
            );

            if ($request->hasSession()) {
                $request->session()->put([
                    'tracked_device_at' => time(),
                    'tracked_device_user' => $userId,
                    'tracked_device_ip' => $ip,
                    'tracked_device_session' => $sessionId,
                ]);
            }
        } catch (\Throwable $e) {
            // Never interrupt user requests if tracking fails (e.g. before migration)
        }
    }

    private function parseUserAgent(string $ua): array
    {
        $deviceType = 'Desktop';
        if (preg_match('/ipad|tablet|playbook|silk|(android(?!.*mobi))/i', $ua)) {
            $deviceType = 'Tablet';
        } elseif (preg_match('/mobile|iphone|ipod|android.*mobi|blackberry|iemobile|opera mini/i', $ua)) {
            $deviceType = 'Mobile';
        }

        $os = 'Otro';
        if (preg_match('/windows nt/i', $ua)) {
            $os = 'Windows';
        } elseif (preg_match('/android/i', $ua)) {
            $os = 'Android';
        } elseif (preg_match('/iphone|ipad|ipod/i', $ua)) {
            $os = 'iOS';
        } elseif (preg_match('/mac os x|macintosh/i', $ua)) {
            $os = 'macOS';
        } elseif (preg_match('/linux/i', $ua)) {
            $os = 'Linux';
        }

        $browser = 'Otro';
        if (preg_match('/edg\//i', $ua)) {
            $browser = 'Edge';
        } elseif (preg_match('/opr\/|opera/i', $ua)) {
            $browser = 'Opera';
        } elseif (preg_match('/chrome|crios/i', $ua) && !preg_match('/edg\//i', $ua)) {
            $browser = 'Chrome';
        } elseif (preg_match('/firefox|fxios/i', $ua)) {
            $browser = 'Firefox';
        } elseif (preg_match('/safari/i', $ua) && !preg_match('/chrome|crios|android/i', $ua)) {
            $browser = 'Safari';
        }

        return [
            'device_type' => $deviceType,
            'os' => $os,
            'browser' => $browser,
        ];
    }
}
