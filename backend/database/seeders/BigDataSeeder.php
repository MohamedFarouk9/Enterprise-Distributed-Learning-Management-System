<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Identity\Domain\Enums\RoleSlug;
use Modules\Identity\Domain\Enums\UserStatus;
use Modules\Identity\Domain\Models\Role;

class BigDataSeeder extends Seeder
{
    private const int TOTAL_USERS = 10_000;

    private const int CHUNK_SIZE = 1_000;

    /** @var list<string> */
    private const array FIRST_NAMES = [
        'Ahmed', 'Mohamed', 'Sara', 'Omar', 'Nadia', 'Khaled', 'Lina', 'Youssef',
        'Mariam', 'Tarek', 'Heba', 'Karim', 'Salma', 'Ziad', 'Rana', 'Hassan',
        'Dina', 'Mostafa', 'Nour', 'Ali',
    ];

    /** @var list<string> */
    private const array LAST_NAMES = [
        'Farouk', 'Hassan', 'Ibrahim', 'Mansour', 'Adel', 'Nasser', 'Samir',
        'Fathy', 'Gamal', 'Kamel', 'Saeed', 'Lotfy', 'Shawky', 'Rizk', 'Badr',
        'Hamdy', 'Soliman', 'Yassin', 'Amer', 'Tawfik',
    ];

    /**
     * Seed high-volume realistic dataset using pre-hashed passwords and chunked bulk inserts.
     */
    public function run(): void
    {
        $startedAt = microtime(true);

        $this->call([
            RbacSeeder::class,
            FeatureFlagSeeder::class,
        ]);

        // Pre-hash once so 10k users insert in ~1-2s instead of 10k x bcrypt cost.
        $passwordHash = Hash::make('DemoPass#2026');

        /** @var array<string, string> $roleIds */
        $roleIds = Role::query()
            ->pluck('id', 'slug')
            ->map(static fn (mixed $id): string => (string) $id)
            ->all();

        $studentRoleId = $roleIds[RoleSlug::Student->value] ?? null;
        $instructorRoleId = $roleIds[RoleSlug::Instructor->value] ?? null;
        $adminRoleId = $roleIds[RoleSlug::Admin->value] ?? null;

        if ($studentRoleId === null || $instructorRoleId === null || $adminRoleId === null) {
            return;
        }

        $firstCount = count(self::FIRST_NAMES);
        $lastCount = count(self::LAST_NAMES);
        $nowTimestamp = time();

        $userChunk = [];
        $pivotChunk = [];

        for ($i = 1; $i <= self::TOTAL_USERS; $i++) {
            $userId = (string) Str::uuid7();
            $first = self::FIRST_NAMES[($i - 1) % $firstCount];
            $last = self::LAST_NAMES[(int) floor(($i - 1) / $firstCount) % $lastCount];
            $createdAt = date('Y-m-d H:i:s', $nowTimestamp - (($i * 3_153) % 31_536_000));

            $isSuspended = ($i % 10) === 0; // ~10% suspended

            $userChunk[] = [
                'id' => $userId,
                'name' => "{$first} {$last}",
                'email' => sprintf('user%05d@loadtest.lms.test', $i),
                'email_verified_at' => $createdAt,
                'password' => $passwordHash,
                'status' => $isSuspended ? UserStatus::Suspended->value : UserStatus::Active->value,
                'remember_token' => null,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ];

            // ~85% student, ~13% instructor, ~2% admin
            $bucket = $i % 100;
            $roleId = match (true) {
                $bucket < 2 => $adminRoleId,
                $bucket < 15 => $instructorRoleId,
                default => $studentRoleId,
            };

            $pivotChunk[] = [
                'user_id' => $userId,
                'role_id' => $roleId,
                'assigned_at' => $createdAt,
            ];

            if (count($userChunk) === self::CHUNK_SIZE || $i === self::TOTAL_USERS) {
                DB::table('users')->insertOrIgnore($userChunk);
                DB::table('user_role')->insertOrIgnore($pivotChunk);

                $userChunk = [];
                $pivotChunk = [];
            }
        }

        $elapsedMs = (int) round((microtime(true) - $startedAt) * 1000);
        $this->command?->info(sprintf('Seeded %d load-test users in %d ms.', self::TOTAL_USERS, $elapsedMs));
    }
}
