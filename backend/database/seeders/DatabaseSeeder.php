<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Modules\Identity\Domain\Enums\RoleSlug;
use Modules\Identity\Domain\Models\Role;
use Modules\Identity\Domain\Models\User;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RbacSeeder::class);

        $user = User::query()->firstOrCreate(
            ['email' => 'test@example.com'],
            User::factory()->raw([
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]),
        );

        $studentRole = Role::query()->where('slug', RoleSlug::Student->value)->first();

        if ($studentRole !== null) {
            $user->roles()->syncWithoutDetaching([(string) $studentRole->getKey()]);
        }
    }
}
