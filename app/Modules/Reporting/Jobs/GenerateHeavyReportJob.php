<?php

namespace App\Modules\Reporting\Jobs;

use App\Models\User;
use App\Modules\Core\Contracts\NotificationServiceContract;
use App\Modules\Reporting\Contracts\ReportRunnerContract;
use App\Modules\Reporting\DTOs\ReportFilters;
use App\Modules\Reporting\Notifications\ReportExportReadyNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateHeavyReportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly string $reportKey,
        public readonly ReportFilters $filters,
        public readonly string $format,
        public readonly int $userId,
        public readonly string $disk = 'local',
    ) {}

    public function handle(
        ReportRunnerContract $runner,
        NotificationServiceContract $notifications,
    ): void {
        /** @var User|null $user */
        $user = User::query()->find($this->userId);
        if ($user === null) {
            return;
        }

        $result = $runner->run($this->reportKey, $this->filters, $user);

        $path = $this->format === 'pdf'
            ? $runner->exportPdf($result, $this->disk)
            : $runner->exportExcel($result, $this->disk);

        $notifications->send(
            recipients: [$user],
            notification: new ReportExportReadyNotification(
                reportKey: $result->reportKey,
                reportTitle: $result->title,
                format: $this->format,
                path: $path,
                branchId: $result->branchId,
            ),
        );
    }
}
