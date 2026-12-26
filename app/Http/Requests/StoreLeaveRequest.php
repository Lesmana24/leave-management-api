<?php

namespace App\Http\Requests;

use App\DTO\CreateLeaveRequestDTO;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class StoreLeaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $timezone = (string) config('leave.timezone', 'Asia/Jakarta');
        $today = CarbonImmutable::now($timezone)->toDateString();
        $maxKb = (int) config('leave.attachment.max_kb', 2048);
        $allowed = implode(',', (array) config('leave.attachment.allowed_extensions', ['pdf', 'jpg', 'jpeg', 'png']));

        return [
            'start_date' => ['required', 'date_format:Y-m-d', "after_or_equal:{$today}"],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'attachment' => ['required', 'file', "mimes:{$allowed}", "max:{$maxKb}"],
        ];
    }

    public function toDTO(): CreateLeaveRequestDTO
    {
        $timezone = (string) config('leave.timezone', 'Asia/Jakarta');

        return new CreateLeaveRequestDTO(
            startDate: CarbonImmutable::createFromFormat('Y-m-d', (string) $this->validated('start_date'), $timezone)->startOfDay(),
            endDate: CarbonImmutable::createFromFormat('Y-m-d', (string) $this->validated('end_date'), $timezone)->startOfDay(),
            reason: (string) $this->validated('reason'),
            attachment: $this->file('attachment'),
        );
    }
}
