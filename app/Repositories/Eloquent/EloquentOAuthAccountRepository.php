<?php

namespace App\Repositories\Eloquent;

use App\Models\OAuthAccount;
use App\Repositories\Contracts\OAuthAccountRepositoryInterface;

class EloquentOAuthAccountRepository implements OAuthAccountRepositoryInterface
{
    public function findByProviderAndId(string $provider, string $providerUserId): ?OAuthAccount
    {
        return OAuthAccount::query()
            ->with('user')
            ->where('provider', $provider)
            ->where('provider_user_id', $providerUserId)
            ->first();
    }

    public function create(array $attributes): OAuthAccount
    {
        return OAuthAccount::query()->create($attributes);
    }
}
