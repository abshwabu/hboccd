<?php

namespace App\Modules\Core\Services;

use App\Models\User;
use Filament\Notifications\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class WorkflowNotificationService
{
    /** @var list<string> */
    public const array FINANCE_AND_ADMIN_ROLES = [
        'Finance/Accountant',
        'Owner/General Manager',
        'Operations Manager',
        'System Administrator',
    ];

    /** @var list<string> */
    public const array MANAGER_AND_ADMIN_ROLES = [
        'Owner/General Manager',
        'Operations Manager',
        'System Administrator',
    ];

    /** @var list<string> */
    public const array WAREHOUSE_ROLES = [
        'Warehouse Manager/Supervisor',
        'Storekeeper',
        'Operations Manager',
    ];

    /**
     * Send an in-app Filament database notification with an optional 1-click CTA button
     * to all active users holding any of the given roles in the branch (or globally).
     *
     * @param  list<string>  $roleNames
     */
    public function notifyRoles(
        int $branchId,
        array $roleNames,
        string $title,
        string $body,
        ?string $actionLabel = null,
        ?string $actionUrl = null,
        ?int $excludeUserId = null,
        string $color = 'primary',
    ): int {
        $recipients = $this->resolveRecipients($branchId, $roleNames, $excludeUserId);
        if ($recipients->isEmpty()) {
            return 0;
        }

        $notification = Notification::make()
            ->title($title)
            ->body($body)
            ->color($color);

        if ($actionLabel !== null && $actionUrl !== null) {
            $notification->actions([
                Action::make('continue')
                    ->label($actionLabel)
                    ->button()
                    ->url($actionUrl)
                    ->markAsRead(),
            ]);
        }

        $notification->sendToDatabase($recipients);

        // Broadcast in real time over Laravel Reverb when broadcasting is enabled
        if (config('broadcasting.default') === 'reverb') {
            try {
                $notification->broadcast($recipients);
            } catch (Throwable $e) {
                Log::warning('Reverb broadcast notification skipped: '.$e->getMessage());
            }
        }

        return $recipients->count();
    }

    /**
     * @param  list<string>  $roleNames
     * @return Collection<int, User>
     */
    private function resolveRecipients(int $branchId, array $roleNames, ?int $excludeUserId): Collection
    {
        $roleIds = DB::table('roles')
            ->whereIn('name', $roleNames)
            ->pluck('id')
            ->all();

        if ($roleIds === []) {
            return collect();
        }

        $userIds = DB::table('role_assignments')
            ->whereIn('role_id', $roleIds)
            ->where(static function ($q) use ($branchId): void {
                $q->whereNull('branch_id')->orWhere('branch_id', $branchId);
            })
            ->distinct()
            ->pluck('user_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->when(
                $excludeUserId !== null,
                static fn (Collection $ids): Collection => $ids->reject(static fn (int $id): bool => $id === $excludeUserId),
            )
            ->values()
            ->all();

        if ($userIds === []) {
            return collect();
        }

        return User::query()
            ->whereIn('id', $userIds)
            ->get();
    }
}
