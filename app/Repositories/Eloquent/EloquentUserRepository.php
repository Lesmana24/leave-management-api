<?php

namespace App\Repositories\Eloquent;

use App\Enums\UserRole;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;

class EloquentUserRepository implements UserRepositoryInterface
{
    public function findById(string $id): ?User
    {
        return User::query()->find($id);
    }

    public function findByEmail(string $email): ?User
    {
        return User::query()->whereRaw('LOWER(email) = ?', [strtolower($email)])->first();
    }

    public function create(array $attributes, UserRole $role): User
    {
        $user = new User;
        $user->fill($attributes);
        $user->forceFill(['role' => $role]);
        $user->save();

        return $user;
    }
}
