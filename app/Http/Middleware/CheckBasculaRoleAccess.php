<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckBasculaRoleAccess
{
    /**
     * Handle an incoming request.
     *
     * Ensures that users with the 'Bascula' / 'Báscula' role can ONLY access
     * the Scale (Báscula) module and required endpoints.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (
            $user &&
            ($user->hasRole('Bascula') || $user->hasRole('Báscula') || $user->hasRole('bascula') || $user->hasRole('báscula')) &&
            !$user->hasRole('Admin')
        ) {
            $routeName = $request->route() ? (string) $request->route()->getName() : '';
            $path = trim($request->path(), '/');

            $allowedRouteNames = [
                'dashboard',
                'documentation.orders.print-data',
                'documentation.shipment-orders.get-sampling',
                'logout',
            ];

            $isAllowedPath = $path === '' ||
                $path === 'dashboard' ||
                str_starts_with($path, 'dashboard/') ||
                $path === 'scale' ||
                str_starts_with($path, 'scale/') ||
                $path === 'production' ||
                str_starts_with($path, 'production/') ||
                str_starts_with($path, 'documentation/shipment-orders/') ||
                $path === 'logout';

            $isAllowed = str_starts_with($routeName, 'scale.') ||
                str_starts_with($routeName, 'production.') ||
                str_starts_with($routeName, 'dashboard.') ||
                in_array($routeName, $allowedRouteNames, true) ||
                $isAllowedPath;

            if (!$isAllowed) {
                return redirect()->route('scale.index');
            }
        }

        return $next($request);
    }
}
