<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ApproveLeaveRequest;
use App\Http\Requests\ListLeaveRequestsRequest;
use App\Http\Requests\RejectLeaveRequest;
use App\Http\Resources\LeaveRequestResource;
use App\Services\LeaveApprovalService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class AdminLeaveController extends Controller
{
    public function __construct(
        private readonly LeaveApprovalService $approvalService,
    ) {}

    public function index(ListLeaveRequestsRequest $request): JsonResponse
    {
        $paginator = $this->approvalService->listAll($request->toDTO(includeAdminFilters: true));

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
