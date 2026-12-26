<?php

namespace App\Repositories\Contracts;

use App\Enums\UserRole;
use App\Models\User;

interface UserRepositoryInterface
{
    public function findById(string $id): ?User;

    public function findByEmail(string $email): ?User;

    public function create(array $attributes, UserRole $role): User;
}
