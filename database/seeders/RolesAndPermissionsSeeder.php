<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    private const USERS_COUNT = 100;
    private const ROLES_COUNT = 6000;
    private const ROLES_PER_USER = 60; // 60 roles per user => 100 * 60 = 6000
    private const PERMISSIONS_COUNT = 200000; // 2 lakh
    private const GUARD_NAME = 'web';
    private const CHUNK_SIZE = 5000;

    /** @var array<int, int> User ids indexed 0..99 */
    private array $userIds = [];

    /**
     * Seed 100 users, 6000 roles (with owner_id), 2 lakh permissions,
     * distribute permissions to roles, assign 60 roles to each user.
     */
    public function run(): void
    {
        $this->command->info('Seeding ' . self::USERS_COUNT . ' users...');
        $this->seedUsers();
        $this->command->info('Seeding ' . self::PERMISSIONS_COUNT . ' permissions...');
        $this->seedPermissions();
        $this->command->info('Seeding ' . self::ROLES_COUNT . ' roles (with owner_id)...');
        $this->seedRoles();
        $this->command->info('Assigning permissions to roles...');
        $this->assignPermissionsToRoles();
        $this->command->info('Assigning 60 roles to each user...');
        $this->assignRolesToUsers();
        $this->assignRolesToFirstUserIfExists();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->command->info('Done.');
    }

    private function seedUsers(): void
    {
        $users = User::factory(self::USERS_COUNT)->create();
        $this->userIds = $users->pluck('id')->values()->all();
        $this->command->getOutput()->writeln('Created users: ' . count($this->userIds));
    }

    /**
     * If a user exists before our 100 (e.g. Test User from DatabaseSeeder),
     * assign them the first 60 roles so User::first()->getAllPermissions() works.
     */
    private function assignRolesToFirstUserIfExists(): void
    {
        $firstUserId = min($this->userIds);
        $existingUserIds = User::where('id', '<', $firstUserId)->pluck('id');
        if ($existingUserIds->isEmpty()) {
            return;
        }
        $modelType = 'App\Models\User';
        $rows = [];
        foreach ($existingUserIds as $userId) {
            for ($roleId = 1; $roleId <= self::ROLES_PER_USER; $roleId++) {
                $rows[] = ['role_id' => $roleId, 'model_id' => $userId, 'model_type' => $modelType];
            }
        }
        if ($rows !== []) {
            DB::table('model_has_roles')->insert($rows);
        }
    }

    private function seedPermissions(): void
    {
        $now = now();
        for ($offset = 0; $offset < self::PERMISSIONS_COUNT; $offset += self::CHUNK_SIZE) {
            $chunkSize = min(self::CHUNK_SIZE, self::PERMISSIONS_COUNT - $offset);
            $rows = [];
            for ($i = 0; $i < $chunkSize; $i++) {
                $num = $offset + $i + 1;
                $rows[] = [
                    'name' => 'permission_' . $num,
                    'guard_name' => self::GUARD_NAME,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            DB::table('permissions')->insert($rows);
            $this->command->getOutput()->write('.');
        }
        $this->command->newLine();
    }

    private function seedRoles(): void
    {
        $now = now();
        for ($offset = 0; $offset < self::ROLES_COUNT; $offset += self::CHUNK_SIZE) {
            $chunkSize = min(self::CHUNK_SIZE, self::ROLES_COUNT - $offset);
            $rows = [];
            for ($i = 0; $i < $chunkSize; $i++) {
                $num = $offset + $i + 1;
                $ownerIndex = (int) floor(($num - 1) / self::ROLES_PER_USER);
                $ownerId = $this->userIds[$ownerIndex] ?? null;
                $rows[] = [
                    'name' => 'role_' . $num,
                    'guard_name' => self::GUARD_NAME,
                    'owner_id' => $ownerId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            DB::table('roles')->insert($rows);
            $this->command->getOutput()->write('.');
        }
        $this->command->newLine();
    }

    private function assignPermissionsToRoles(): void
    {
        $roleCount = self::ROLES_COUNT;
        $permissionsPerRole = (int) ceil(self::PERMISSIONS_COUNT / $roleCount);
        $pivotChunkSize = 10000;
        $rows = [];
        $permissionId = 1;
        for ($roleId = 1; $roleId <= $roleCount; $roleId++) {
            for ($j = 0; $j < $permissionsPerRole && $permissionId <= self::PERMISSIONS_COUNT; $j++, $permissionId++) {
                $rows[] = [
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ];
                if (count($rows) >= $pivotChunkSize) {
                    DB::table('role_has_permissions')->insert($rows);
                    $rows = [];
                    $this->command->getOutput()->write('.');
                }
            }
        }
        if ($rows !== []) {
            DB::table('role_has_permissions')->insert($rows);
        }
        $this->command->newLine();
    }

    private function assignRolesToUsers(): void
    {
        $modelType = 'App\Models\User';
        $pivotChunkSize = 5000;
        $rows = [];
        for ($userIndex = 0; $userIndex < self::USERS_COUNT; $userIndex++) {
            $userId = $this->userIds[$userIndex];
            $startRoleId = $userIndex * self::ROLES_PER_USER + 1;
            $endRoleId = ($userIndex + 1) * self::ROLES_PER_USER;
            for ($roleId = $startRoleId; $roleId <= $endRoleId; $roleId++) {
                $rows[] = [
                    'role_id' => $roleId,
                    'model_id' => $userId,
                    'model_type' => $modelType,
                ];
                if (count($rows) >= $pivotChunkSize) {
                    DB::table('model_has_roles')->insert($rows);
                    $rows = [];
                    $this->command->getOutput()->write('.');
                }
            }
        }
        if ($rows !== []) {
            DB::table('model_has_roles')->insert($rows);
        }
        $this->command->newLine();
    }
}
