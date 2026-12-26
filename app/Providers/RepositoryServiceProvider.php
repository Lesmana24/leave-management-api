<?php

namespace App\Providers;

use App\Repositories\Contracts\LeaveAuditLogRepositoryInterface;
use App\Repositories\Contracts\LeaveQuotaRepositoryInterface;
use App\Repositories\Contracts\LeaveRequestRepositoryInterface;
use App\Repositories\Contracts\OAuthAccountRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Repositories\Eloquent\EloquentLeaveAuditLogRepository;
use App\Repositories\Eloquent\EloquentLeaveQuotaRepository;
use App\Repositories\Eloquent\EloquentLeaveRequestRepository;
use App\Repositories\Eloquent\EloquentOAuthAccountRepository;
use App\Repositories\Eloquent\EloquentUserRepository;
use Illuminate\Support\ServiceProvider;

class RepositoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(UserRepositoryInterface::class, EloquentUserRepository::class);
        $this->app->bind(OAuthAccountRepositoryInterface::class, EloquentOAuthAccountRepository::class);
        $this->app->bind(LeaveQuotaRepositoryInterface::class, EloquentLeaveQuotaRepository::class);
        $this->app->bind(LeaveRequestRepositoryInterface::class, EloquentLeaveRequestRepository::class);
        $this->app->bind(LeaveAuditLogRepositoryInterface::class, EloquentLeaveAuditLogRepository::class);
    }
}
