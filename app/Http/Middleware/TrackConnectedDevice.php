<?php

namespace App\Http\Middleware;

use App\Models\ConnectedDevice;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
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

    private function shouldTrack(Request $request): bool
    {
        if ($request->is('up', 'build/*', 'storage/*', 'images/*', 'favicon.ico')) {
            return false;
        }

        $userId = auth()->id();
        $ip = $request->ip();

        if (!$request->hasSession()) {
            return true;
        }

        $lastTrackedAt = (int) $request->session()->get('tracked_device_at', 0);
        $lastUserId = $request->session()->get('tracked_device_user');
        $lastIp = $request->session()->get('tracked_device_ip');

        if ($lastUserId !== $userId || $lastIp !== $ip) {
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

            $existing = ConnectedDevice::where('device_id', $deviceId)->first();

            ConnectedDevice::updateOrCreate(
                ['device_id' => $deviceId],
                [
                    'user_id' => $userId ?? $existing?->user_id,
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
