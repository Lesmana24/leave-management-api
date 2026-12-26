<?php

namespace App\Services;

use App\DTO\RegisterUserDTO;
use App\Enums\UserRole;
use App\Models\User;
use App\Repositories\Contracts\LeaveQuotaRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthService
{
    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly LeaveQuotaRepositoryInterface $quotas,
    ) {}

    /**
     * @return array{user: User, token: string}
     */
    public function register(RegisterUserDTO $dto): array
    {
        return DB::transaction(function () use ($dto) {
            $user = $this->users->create([
                'name' => $dto->name,
                'email' => strtolower($dto->email),
                'password' => $dto->password,
            ], UserRole::EMPLOYEE);

            $currentYear = CarbonImmutable::now(config('leave.timezone', 'Asia/Jakarta'))->year;
            $this->quotas->findOrCreateForYear($user->id, $currentYear);

            $token = $user->createToken('api-token')->plainTextToken;

            return [
                'user' => $user,
                'token' => $token,
            ];
        });
    }

    /**
     * @return array{user: User, token: string}
     *
     * @throws AuthenticationException
     */
    public function login(string $email, string $password): array
    {
        $user = $this->users->findByEmail($email);

        if ($user === null || $user->password === null || ! Hash::check($password, $user->password)) {
            throw new AuthenticationException('Invalid email or password.');
        }

        $token = $user->createToken('api-token')->plainTextToken;

        return [
            'user' => $user,
            'token' => $token,
        ];
    }

    public function logout(User $user): void
    {
        $token = $user->currentAccessToken();

        if ($token !== null && method_exists($token, 'delete')) {
            $token->delete();
        }
    }
}
