<?php

namespace App\Services;

use App\DTO\OAuthUserDTO;
use App\Enums\UserRole;
use App\Exceptions\OAuthAccountException;
use App\Exceptions\UnsupportedOAuthProviderException;
use App\Models\User;
use App\Repositories\Contracts\LeaveQuotaRepositoryInterface;
use App\Repositories\Contracts\OAuthAccountRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class OAuthService
{
    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly OAuthAccountRepositoryInterface $oauthAccounts,
        private readonly LeaveQuotaRepositoryInterface $quotas,
    ) {}

    public function ensureProviderAllowed(string $provider): string
    {
        $normalized = strtolower($provider);
        $allowed = config('leave.oauth.allowed_providers', ['google', 'github']);

        if (! in_array($normalized, $allowed, true)) {
            throw new UnsupportedOAuthProviderException($provider);
        }

        return $normalized;
    }

    public function getRedirectUrl(string $provider): string
    {
        $normalized = $this->ensureProviderAllowed($provider);

        return Socialite::driver($normalized)
            ->stateless()
            ->redirect()
            ->getTargetUrl();
    }

    /**
     * @return array{user: User, token: string, is_new_user: bool}
     */
    public function handleCallback(string $provider): array
    {
        $normalized = $this->ensureProviderAllowed($provider);

        try {
            $socialUser = Socialite::driver($normalized)->stateless()->user();
        } catch (Throwable) {
            throw new OAuthAccountException('Failed to authenticate with OAuth provider. Please try again.');
        }

        $dto = $this->mapSocialiteUser($normalized, $socialUser);

        return $this->authenticateOrRegister($dto);
    }

    /**
     * @return array{user: User, token: string, is_new_user: bool}
     */
    public function authenticateOrRegister(OAuthUserDTO $dto): array
    {
        if (trim($dto->email) === '') {
            throw new OAuthAccountException('OAuth provider did not return an email address.');
        }

        return DB::transaction(function () use ($dto) {
            $existingAccount = $this->oauthAccounts->findByProviderAndId(
                $dto->provider,
                $dto->providerUserId,
            );

            if ($existingAccount !== null) {
                $user = $existingAccount->user;
                $token = $user->createToken("oauth-{$dto->provider}")->plainTextToken;

                return [
                    'user' => $user,
                    'token' => $token,
                    'is_new_user' => false,
                ];
            }

            $existingUser = $this->users->findByEmail($dto->email);

            if ($existingUser !== null) {
                if (! $dto->emailVerified) {
                    throw new OAuthAccountException(
                        'Cannot link OAuth account because the email is not verified by the provider.'
                    );
                }

                $this->oauthAccounts->create([
                    'user_id' => $existingUser->id,
                    'provider' => $dto->provider,
                    'provider_user_id' => $dto->providerUserId,
                    'avatar_url' => $dto->avatarUrl,
                ]);

                if ($existingUser->email_verified_at === null) {
                    $existingUser->forceFill(['email_verified_at' => now()])->save();
                }

                $token = $existingUser->createToken("oauth-{$dto->provider}")->plainTextToken;

                return [
                    'user' => $existingUser,
                    'token' => $token,
                    'is_new_user' => false,
                ];
            }

            $newUser = $this->users->create([
                'name' => $dto->name !== '' ? $dto->name : 'Employee',
                'email' => strtolower($dto->email),
                'password' => null,
                'email_verified_at' => $dto->emailVerified ? now() : null,
            ], UserRole::EMPLOYEE);

            $this->oauthAccounts->create([
                'user_id' => $newUser->id,
                'provider' => $dto->provider,
                'provider_user_id' => $dto->providerUserId,
                'avatar_url' => $dto->avatarUrl,
            ]);

            $currentYear = CarbonImmutable::now(config('leave.timezone', 'Asia/Jakarta'))->year;
            $this->quotas->findOrCreateForYear($newUser->id, $currentYear);

            $token = $newUser->createToken("oauth-{$dto->provider}")->plainTextToken;

            return [
                'user' => $newUser,
                'token' => $token,
                'is_new_user' => true,
            ];
        });
    }

    private function mapSocialiteUser(string $provider, SocialiteUser $socialUser): OAuthUserDTO
    {
        $raw = method_exists($socialUser, 'getRaw') ? (array) $socialUser->getRaw() : [];

        $emailVerified = match ($provider) {
            'google' => (bool) ($raw['email_verified'] ?? $raw['verified_email'] ?? false),
            'github' => (bool) ($raw['verified'] ?? false),
            default => false,
        };

        return new OAuthUserDTO(
            provider: $provider,
            providerUserId: (string) $socialUser->getId(),
            name: (string) ($socialUser->getName() ?: $socialUser->getNickname() ?: 'Employee'),
            email: (string) ($socialUser->getEmail() ?? ''),
            emailVerified: $emailVerified,
            avatarUrl: $socialUser->getAvatar(),
        );
    }
}
