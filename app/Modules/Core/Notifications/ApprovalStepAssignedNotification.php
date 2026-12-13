<?php

namespace App\Modules\Core\Notifications;

use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\ApprovalStep;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ApprovalStepAssignedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly ApprovalRequest $approvalRequest,
        public readonly ApprovalStep $step,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Approval Required: {$this->approvalRequest->approvable_type} #{$this->approvalRequest->approvable_id}")
            ->line("Step {$this->step->sequence} ({$this->step->role_key}) requires your approval.")
            ->line("Document value: ETB {$this->approvalRequest->value}");
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'approval_request_id' => $this->approvalRequest->id,
            'approval_step_id' => $this->step->id,
            'sequence' => $this->step->sequence,
            'role_key' => $this->step->role_key,
            'approvable_type' => $this->approvalRequest->approvable_type,
            'approvable_id' => $this->approvalRequest->approvable_id,
            'value' => $this->approvalRequest->value,
        ];
    }
}
