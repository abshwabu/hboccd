<?php

namespace App\Modules\Reporting\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ScheduledReportMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly string $reportTitle,
        public readonly string $frequency,
        public readonly string $format,
        public readonly string $storagePath,
        public readonly string $disk = 'local',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: sprintf('[Haji Buno OCCD] %s (%s)', $this->reportTitle, ucfirst($this->frequency)),
        );
    }

    public function content(): Content
    {
        return new Content(
            htmlString: sprintf(
                '<p>Attached is your scheduled %s report: <strong>%s</strong> (%s).</p>',
                e($this->frequency),
                e($this->reportTitle),
                strtoupper(e($this->format)),
            ),
        );
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromStorageDisk($this->disk, $this->storagePath),
        ];
    }
}
