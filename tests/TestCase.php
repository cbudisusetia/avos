<?php

namespace Tests;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function seedBase(): void
    {
        $this->seed(DatabaseSeeder::class);
    }

    protected function userWithRoles(array $roles, array $attrs = []): User
    {
        $user = User::create(array_merge([
            'name' => 'Test '.implode('+', $roles),
            'username' => 'u'.uniqid(),
            'password' => 'secret123',
        ], $attrs));
        $user->roles()->sync(Role::whereIn('code', $roles)->pluck('id'));

        return $user->fresh();
    }
}
