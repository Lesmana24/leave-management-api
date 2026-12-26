<?php

namespace App\Http\Controllers\Api\V1;

use App\DTO\LeaveRequestFilterDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreLeaveRequest;
use App\Http\Resources\LeaveAuditLogResource;
use App\Http\Resources\LeaveQuotaResource;
use App\Http\Resources\LeaveRequestResource;
use App\Services\LeaveRequestService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeaveRequestController extends Controller
{
    public function __construct(
        private readonly LeaveRequestService $leaveRequestService,
    ) {}

    public function quota(Request $request): JsonResponse
    {
        $year = $request->filled('year') ? (int) $request->query('year') : null;
        $quota = $this->leaveRequestService->getQuotaSummary($request->user(), $year);

        return ApiResponse::success(
            data: new LeaveQuotaResource($quota),
            message: 'Leave quota retrieved.',
        );
    }

    public function store(StoreLeaveRequest $request): JsonResponse
    {
        $leaveRequest = $this->leaveRequestService->submit($request->user(), $request->toDTO());
        $quota = $this->leaveRequestService->getQuotaSummary($request->user(), $leaveRequest->quota_year);

        return ApiResponse::success(
            data: [
                'leave_request' => new LeaveRequestResource($leaveRequest),
                'quota' => new LeaveQuotaResource($quota),
            ],
            message: 'Leave request submitted successfully.',
            status: Response::HTTP_CREATED,
        );
    }

    public function myRequests(Request $request): JsonResponse
    {
        $filter = new LeaveRequestFilterDTO(
            status: $request->filled('status') ? (string) $request->query('status') : null,
            year: $request->filled('year') ? (int) $request->query('year') : null,
            perPage: max(1, min(100, (int) $request->query('per_page', 15))),
        );

        $paginator = $this->leaveRequestService->listOwn($request->user(), $filter);

        return ApiResponse::paginated(
            paginator: $paginator,
            items: LeaveRequestResource::collection($paginator->items()),
            message: 'Leave requests retrieved.',
        );
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $leaveRequest = $this->leaveRequestService->getDetailAuthorized($request->user(), $id);

        return ApiResponse::success(
            data: new LeaveRequestResource($leaveRequest),
            message: 'Leave request retrieved.',
        );
    }

    public function downloadAttachment(Request $request, string $id): StreamedResponse
    {
        return $this->leaveRequestService->downloadAttachmentAuthorized($request->user(), $id);
    }

    public function auditLogs(Request $request, string $id): JsonResponse
    {
        $logs = $this->leaveRequestService->getAuditLogsAuthorized($request->user(), $id);

        return ApiResponse::success(
            data: LeaveAuditLogResource::collection($logs),
            message: 'Audit logs retrieved.',
        );
    }
}
