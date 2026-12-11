<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class LocalInstall
{
    public const LOCK = 'seminary-local-install';

    public function handle(Request $request, Closure $next): Response
    {
        $lock = Cache::store('file')->lock(self::LOCK, 900);
        try {
            $lock->block(3);
        } catch (LockTimeoutException) {
            abort(503, 'Hệ thống đang xử lý một thao tác khác. Hãy thử lại.');
        }

        try {
            $user = $request->user();
            if ($user && $request->session()->has(Auth::guard()->getName())
                && ($request->session()->get('account_session') !== $user->fresh()?->getRememberToken())) {
                Auth::logoutCurrentDevice();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return to_route('login')->with('notice', 'Hãy đăng nhập lại để tiếp tục.');
            }

            return $next($request);
        } finally {
            $lock->release();
        }
    }
}
