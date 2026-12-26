<?php

namespace App\DTO;

readonly class ReviewLeaveRequestDTO
{
    public function __construct(
        public string $leaveRequestId,
        public ?string $reviewNote = null,
    ) {}
}
