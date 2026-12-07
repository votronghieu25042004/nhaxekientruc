<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    /**
     * Yêu cầu bắt buộc đăng nhập và kiểm tra đúng vai trò được phép truy cập.
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = Auth::user();
        if (!$user) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Vui lòng đăng nhập tài khoản để thực hiện chức năng này.',
                ], 401);
            }
            return redirect()->guest(route('login'))
                ->withErrors(['auth' => 'Vui lòng đăng nhập tài khoản phù hợp để truy cập khu vực này!']);
        }

        $status = strtoupper((string) ($user->status ?? 'ACTIVE'));
        if (in_array($status, ['LOCKED', 'DELETED'], true)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tài khoản của bạn hiện đang bị khóa hoặc không còn hiệu lực.',
                ], 403);
            }
            return redirect()->route('login')
                ->withErrors(['email' => 'Tài khoản của bạn hiện đang bị khóa hoặc không còn hiệu lực.']);
        }

        $userRole = strtolower(trim((string) ($user->role ?? 'customer')));
        $allowedRoles = array_map(fn ($r) => strtolower(trim($r)), $roles);

        if (!empty($allowedRoles) && !in_array($userRole, $allowedRoles, true)) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Bạn không có quyền truy cập khu vực hoặc thao tác này.',
                ], 403);
            }
            abort(403, 'Bạn không có quyền truy cập khu vực này. Vui lòng đăng nhập bằng đúng tài khoản được cấp quyền.');
        }

        return $next($request);
    }
}
