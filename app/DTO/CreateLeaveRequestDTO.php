<?php

namespace App\DTO;

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;

readonly class CreateLeaveRequestDTO
{
    public function __construct(
        public CarbonImmutable $startDate,
        public CarbonImmutable $endDate,
        public string $reason,
        public UploadedFile $attachment,
    ) {}
}
