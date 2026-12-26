<?php

namespace App\DTO;

readonly class LeaveRequestFilterDTO
{
    public function __construct(
        public ?string $status = null,
        public ?int $year = null,
        public ?string $userId = null,
        public ?string $search = null,
        public int $perPage = 15,
    ) {}
}
