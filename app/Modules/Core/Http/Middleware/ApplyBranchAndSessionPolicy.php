<?php

namespace App\Modules\Core\Http\Middleware;

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ApplyBranchAndSessionPolicy
{
    public const string SESSION_LAST_ACTIVITY_KEY = 'core.last_activity_at';

    public function __construct(private readonly BranchContextContract $branchContext) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $request->hasSession()) {
            $timeoutMinutes = (int) config('core.session_timeout_minutes', 30);
            $lastActivity = $request->session()->get(self::SESSION_LAST_ACTIVITY_KEY);
            $now = CarbonImmutable::now()->getTimestamp();

            if ($timeoutMinutes > 0 && is_int($lastActivity) && ($now - $lastActivity) > ($timeoutMinutes * 60)) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect('/admin/login');
            }

            $request->session()->put(self::SESSION_LAST_ACTIVITY_KEY, $now);
            $this->branchContext->resolveForUser($user);
        }

        return $next($request);
    }
}
