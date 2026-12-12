<?php

declare(strict_types=1);

namespace Modules\Identity\Presentation\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Identity\Domain\Models\User;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks requests from suspended accounts even if they hold an unexpired Sanctum
 * token, and immediately revokes all their tokens so subsequent calls fail at auth.
 */
final class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->isSuspended()) {
            $user->tokens()->delete();

            return response()->json([
                'message' => 'Your account has been suspended.',
                'code' => 'ACCOUNT_SUSPENDED',
            ], 403);
        }

        return $next($request);
    }
}
