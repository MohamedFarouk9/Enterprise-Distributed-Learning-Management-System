<?php

declare(strict_types=1);

namespace Modules\Governance\Presentation\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Governance\Contracts\FeatureFlagManager;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route guard enforcing Global & Per-Feature Kill-Switch flags in < 1ms.
 */
final readonly class EnsureFeatureEnabled
{
    public function __construct(
        private FeatureFlagManager $flags,
    ) {}

    public function handle(Request $request, Closure $next, string $flagKey): Response
    {
        if (! $this->flags->isEnabled($flagKey)) {
            $code = str_starts_with($flagKey, 'ai.')
                ? 'AI_FEATURE_DISABLED'
                : 'FEATURE_DISABLED';

            return response()->json([
                'message' => 'This feature is currently disabled.',
                'code' => $code,
                'feature' => $flagKey,
            ], 503);
        }

        return $next($request);
    }
}
