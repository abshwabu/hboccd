<?php

namespace App\Modules\Reporting\Notifications;

use Illuminate\Notifications\Notification;

class ReportExportReadyNotification extends Notification
{
    public function __construct(
        public readonly string $reportKey,
        public readonly string $reportTitle,
        public readonly string $format,
        public readonly string $path,
        public readonly ?int $branchId = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'report.export_ready',
            'title' => "Report ready: {$this->reportTitle}",
            'body' => "Your {$this->format} export for {$this->reportTitle} is ready.",
            'report_key' => $this->reportKey,
            'format' => $this->format,
            'path' => $this->path,
            'branch_id' => $this->branchId,
        ];
    }
}
