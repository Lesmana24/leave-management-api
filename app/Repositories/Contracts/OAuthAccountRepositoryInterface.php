<?php

namespace App\Repositories\Contracts;

use App\Models\OAuthAccount;

interface OAuthAccountRepositoryInterface
{
    public function findByProviderAndId(string $provider, string $providerUserId): ?OAuthAccount;

    public function create(array $attributes): OAuthAccount;
}
