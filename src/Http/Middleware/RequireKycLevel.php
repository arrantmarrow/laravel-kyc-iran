<?php
declare(strict_types=1);

namespace KycIran\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use KycIran\Services\Kyc;

/** Route::middleware('kyc.level:2') */
final class RequireKycLevel
{
    public function __construct(private Kyc $kyc)
    {
    }

    public function handle(Request $request, Closure $next, string $level = '1')
    {
        $user = $request->user();
        if (!$user || $this->kyc->level((int) $user->getAuthIdentifier()) < (int) $level) {
            return response()->json([
                'message' => __('kyc::messages.level_required', ['level' => (int) $level]),
                'required_level' => (int) $level,
            ], 403);
        }
        return $next($request);
    }
}
