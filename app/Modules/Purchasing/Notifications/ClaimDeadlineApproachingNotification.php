<?php

namespace App\Modules\Purchasing\Notifications;

use App\Modules\Purchasing\Models\Claim;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ClaimDeadlineApproachingNotification extends Notification
{
    use Queueable;

    public function __construct(public readonly Claim $claim) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Supplier Claim Deadline Approaching: {$this->claim->claim_no}")
            ->line("Claim {$this->claim->claim_no} ({$this->claim->claim_type}, {$this->claim->amount} ETB) expires on {$this->claim->deadline->toDateString()}.");
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => "Supplier Claim Deadline Approaching: {$this->claim->claim_no}",
            'body' => "Claim {$this->claim->claim_no} ({$this->claim->claim_type}, {$this->claim->amount} ETB) expires on {$this->claim->deadline->toDateString()}.",
            'claim_id' => $this->claim->id,
            'claim_no' => $this->claim->claim_no,
            'deadline' => $this->claim->deadline->toDateString(),
        ];
    }
}
