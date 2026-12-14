<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Modules\Identity\Domain\Enums\RoleSlug;
use Modules\Identity\Domain\Enums\UserStatus;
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
        $this->call([
            RbacSeeder::class,
            FeatureFlagSeeder::class,
        ]);

        $demoAccounts = [
            [
                'name' => 'Platform Admin',
                'email' => 'admin@lms.test',
                'password' => 'AdminPass#2026',
                'role' => RoleSlug::Admin,
            ],
            [
                'name' => 'Lead Instructor',
                'email' => 'instructor@lms.test',
                'password' => 'InstructorPass#2026',
                'role' => RoleSlug::Instructor,
            ],
            [
                'name' => 'Demo Student',
                'email' => 'student@lms.test',
                'password' => 'StudentPass#2026',
                'role' => RoleSlug::Student,
            ],
        ];

        foreach ($demoAccounts as $account) {
            $user = User::query()->updateOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'password' => $account['password'],
                    'email_verified_at' => now(),
                    'status' => UserStatus::Active,
                ],
            );

            $role = Role::query()->where('slug', $account['role']->value)->first();

            if ($role !== null) {
                $user->roles()->sync([(string) $role->getKey()]);
            }
        }
    }
}
