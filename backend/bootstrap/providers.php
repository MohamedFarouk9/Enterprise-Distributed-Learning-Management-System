<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use Modules\Governance\Providers\GovernanceServiceProvider;
use Modules\Identity\Providers\IdentityServiceProvider;

return [
    AppServiceProvider::class,
    IdentityServiceProvider::class,
    GovernanceServiceProvider::class,
];
