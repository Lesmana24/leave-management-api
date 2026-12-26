<?php

namespace App\Http\Controllers\Api\V1;

use App\DTO\LeaveRequestFilterDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\ApproveLeaveRequest;
use App\Http\Requests\RejectLeaveRequest;
use App\Http\Resources\LeaveRequestResource;
use App\Services\LeaveApprovalService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminLeaveController extends Controller
{
    public function __construct(
        private readonly LeaveApprovalService $approvalService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filter = new LeaveRequestFilterDTO(
            status: $request->filled('status') ? (string) $request->query('status') : null,
            year: $request->filled('year') ? (int) $request->query('year') : null,
            userId: $request->filled('user_id') ? (string) $request->query('user_id') : null,
            search: $request->filled('search') ? trim((string) $request->query('search')) : null,
            perPage: max(1, min(100, (int) $request->query('per_page', 15))),
        );

        $paginator = $this->approvalService->listAll($filter);

        return ApiResponse::paginated(
            paginator: $paginator,
            items: LeaveRequestResource::collection($paginator->items()),
            message: 'All leave requests retrieved.',
        );
    }

    public function approve(ApproveLeaveRequest $request, string $id): JsonResponse
    {
        $leaveRequest = $this->approvalService->approve(
            admin: $request->user(),
            leaveRequestId: $id,
            reviewNote: $request->validated('review_note'),
        );

        return ApiResponse::success(
            data: new LeaveRequestResource($leaveRequest),
            message: 'Leave request approved successfully.',
        );
    }

    public function reject(RejectLeaveRequest $request, string $id): JsonResponse
    {
        $leaveRequest = $this->approvalService->reject(
            admin: $request->user(),
            leaveRequestId: $id,
            reviewNote: (string) $request->validated('review_note'),
        );

        return ApiResponse::success(
            data: new LeaveRequestResource($leaveRequest),
            message: 'Leave request rejected successfully.',
        );
    }
}
