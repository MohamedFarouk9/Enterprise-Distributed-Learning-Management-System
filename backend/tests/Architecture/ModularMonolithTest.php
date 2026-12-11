<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Modular Monolith Architecture & Security Guardrails
|--------------------------------------------------------------------------
| These tests run automatically in CI and locally via `composer check` to
| guarantee that none of the 5 engineers accidentally break module
| boundaries, introduce debug calls, or leak infrastructure into Domain.
*/

arch('php preset')
    ->preset()
    ->php();

arch('security preset')
    ->preset()
    ->security();

arch('modules and shared kernel use strict types')
    ->expect(['Modules', 'Shared'])
    ->toUseStrictTypes();

arch('shared kernel never depends on domain modules')
    ->expect('Shared')
    ->not->toUse('Modules');

arch('identity domain never depends on presentation or infrastructure')
    ->expect('Modules\Identity\Domain')
    ->not->toUse([
        'Modules\Identity\Presentation',
        'Modules\Identity\Infrastructure',
    ]);

arch('governance domain never depends on presentation or infrastructure')
    ->expect('Modules\Governance\Domain')
    ->not->toUse([
        'Modules\Governance\Presentation',
        'Modules\Governance\Infrastructure',
    ]);

arch('identity only talks to governance via contracts')
    ->expect('Modules\Identity')
    ->not->toUse([
        'Modules\Governance\Domain',
        'Modules\Governance\Application',
        'Modules\Governance\Infrastructure',
        'Modules\Governance\Presentation',
    ]);

arch('governance only talks to identity via contracts')
    ->expect('Modules\Governance')
    ->not->toUse([
        'Modules\Identity\Domain',
        'Modules\Identity\Application',
        'Modules\Identity\Infrastructure',
        'Modules\Identity\Presentation',
    ]);

arch('no debug functions left in codebase')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r'])
    ->not->toBeUsed();
