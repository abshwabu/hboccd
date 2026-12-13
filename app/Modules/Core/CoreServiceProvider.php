<?php

namespace App\Modules\Core;

use App\Models\User;
use App\Modules\Core\Console\Commands\DetectDocumentGapsCommand;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\ApprovalServiceContract;
use App\Modules\Core\Contracts\AttachmentServiceContract;
use App\Modules\Core\Contracts\AuditLoggerContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Contracts\DeviationServiceContract;
use App\Modules\Core\Contracts\DocumentNumberContract;
use App\Modules\Core\Contracts\NotificationServiceContract;
use App\Modules\Core\Contracts\ReversalApprovalCheckerContract;
use App\Modules\Core\Contracts\SeparationOfDutiesContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Core\Contracts\SmsChannelContract;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Core\Models\ApprovalRule;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\DeviationLog;
use App\Modules\Core\Policies\ApprovalRulePolicy;
use App\Modules\Core\Policies\AuditLogPolicy;
use App\Modules\Core\Policies\BranchPolicy;
use App\Modules\Core\Policies\DeviationLogPolicy;
use App\Modules\Core\Policies\UserPolicy;
use App\Modules\Core\Services\AccessService;
use App\Modules\Core\Services\ApprovalService;
use App\Modules\Core\Services\AttachmentService;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\AuthService;
use App\Modules\Core\Services\BranchContext;
use App\Modules\Core\Services\DefaultReversalApprovalChecker;
use App\Modules\Core\Services\DeviationService;
use App\Modules\Core\Services\DocumentGapDetector;
use App\Modules\Core\Services\DocumentNumberService;
use App\Modules\Core\Services\LogSmsChannel;
use App\Modules\Core\Services\NotificationService;
use App\Modules\Core\Services\PasswordPolicy;
use App\Modules\Core\Services\SeparationOfDutiesService;
use App\Modules\Core\Services\SettingsService;
use App\Modules\Core\Services\TotpService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(BranchContext::class, function ($app): BranchContext {
            return new BranchContext($app['session.store']);
        });

        $this->app->alias(BranchContext::class, BranchContextContract::class);
        $this->app->singleton(AccessService::class);
        $this->app->alias(AccessService::class, AccessServiceContract::class);
        $this->app->singleton(SettingsService::class);
        $this->app->alias(SettingsService::class, SettingsContract::class);
        $this->app->singleton(DocumentNumberService::class);
        $this->app->alias(DocumentNumberService::class, DocumentNumberContract::class);
        $this->app->singleton(DocumentGapDetector::class);
        $this->app->singleton(DefaultReversalApprovalChecker::class);
        $this->app->alias(DefaultReversalApprovalChecker::class, ReversalApprovalCheckerContract::class);
        $this->app->singleton(ApprovalService::class);
        $this->app->alias(ApprovalService::class, ApprovalServiceContract::class);
        $this->app->singleton(SeparationOfDutiesService::class);
        $this->app->alias(SeparationOfDutiesService::class, SeparationOfDutiesContract::class);
        $this->app->singleton(AuditLogger::class);
        $this->app->alias(AuditLogger::class, AuditLoggerContract::class);
        $this->app->singleton(DeviationService::class);
        $this->app->alias(DeviationService::class, DeviationServiceContract::class);
        $this->app->singleton(AttachmentService::class);
        $this->app->alias(AttachmentService::class, AttachmentServiceContract::class);
        $this->app->singleton(NotificationService::class);
        $this->app->alias(NotificationService::class, NotificationServiceContract::class);
        $this->app->singleton(LogSmsChannel::class);
        $this->app->alias(LogSmsChannel::class, SmsChannelContract::class);
        $this->app->singleton(TotpService::class);
        $this->app->singleton(AuthService::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                DetectDocumentGapsCommand::class,
            ]);
        }

        Password::defaults(static fn (): Password => PasswordPolicy::rule());
        RolesAndPermissionsSeeder::registerBaselinePermissions();
        SettingsSeeder::registerBaselineDefinitions();

        Gate::policy(Branch::class, BranchPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(ApprovalRule::class, ApprovalRulePolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
        Gate::policy(DeviationLog::class, DeviationLogPolicy::class);

        Gate::before(function (User $user, string $ability, array $arguments = []): ?bool {
            if (! str_contains($ability, '.')) {
                return null;
            }

            $branchId = isset($arguments[0]) && is_int($arguments[0]) ? $arguments[0] : null;

            return app(AccessServiceContract::class)->can($user, $ability, $branchId);
        });
    }
}
