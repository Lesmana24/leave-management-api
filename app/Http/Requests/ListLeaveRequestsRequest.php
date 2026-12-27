<?php

namespace App\Http\Requests;

use App\DTO\LeaveRequestFilterDTO;
use Illuminate\Foundation\Http\FormRequest;

class ListLeaveRequestsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', 'in:pending,approved,rejected'],
            'year' => ['nullable', 'integer', 'digits:4', 'min:2000', 'max:2100'],
            'user_id' => ['nullable', 'uuid'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function toDTO(bool $includeAdminFilters = false): LeaveRequestFilterDTO
    {
        $validated = $this->validated();

        return new LeaveRequestFilterDTO(
            status: isset($validated['status']) ? (string) $validated['status'] : null,
            year: isset($validated['year']) ? (int) $validated['year'] : null,
            userId: $includeAdminFilters && isset($validated['user_id']) ? (string) $validated['user_id'] : null,
            search: $includeAdminFilters && isset($validated['search']) ? trim((string) $validated['search']) : null,
            perPage: isset($validated['per_page']) ? (int) $validated['per_page'] : 15,
        );
    }
}
