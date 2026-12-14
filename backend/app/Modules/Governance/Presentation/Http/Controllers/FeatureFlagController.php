<?php

declare(strict_types=1);

namespace Modules\Governance\Presentation\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Modules\Governance\Contracts\FeatureFlagManager;
use Modules\Governance\Contracts\FeatureFlagState;
use Modules\Governance\Domain\Exceptions\FeatureFlagNotFoundException;
use Modules\Governance\Presentation\Http\Requests\ToggleFeatureFlagRequest;

final class FeatureFlagController
{
    public function index(FeatureFlagManager $flags): JsonResponse
    {
        $states = $flags->all();
        $effectiveMap = [];

        foreach ($states as $state) {
            $effectiveMap[$state->key] = $state->effectiveEnabled;
        }

        return response()->json([
            'data' => array_map(
                static fn (FeatureFlagState $state): array => $state->toArray(),
                $states,
            ),
            'effective_map' => $effectiveMap,
        ]);
    }

    public function toggle(
        ToggleFeatureFlagRequest $request,
        string $key,
        FeatureFlagManager $flags,
    ): JsonResponse {
        $authId = $request->user()?->getAuthIdentifier();
        $actorId = is_string($authId) || is_int($authId) ? (string) $authId : null;

        try {
            $state = $flags->toggle($key, $request->isEnabled(), $actorId);
        } catch (FeatureFlagNotFoundException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'code' => 'FEATURE_FLAG_NOT_FOUND',
            ], 404);
        }

        return response()->json([
            'flag' => $state->toArray(),
        ]);
    }
}
