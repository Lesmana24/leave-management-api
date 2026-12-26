<?php

namespace App\DTO;

readonly class OAuthUserDTO
{
    public function __construct(
        public string $provider,
        public string $providerUserId,
        public string $name,
        public string $email,
        public bool $emailVerified,
        public ?string $avatarUrl = null,
    ) {}
}
