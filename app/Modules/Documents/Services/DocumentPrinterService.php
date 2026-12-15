<?php

namespace App\Modules\Documents\Services;

use App\Models\User;
use App\Modules\Documents\Contracts\DocumentPrinterContract;
use App\Modules\Documents\Models\PrintLog;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

class DocumentPrinterService implements DocumentPrinterContract
{
    public function __construct(
        private readonly QrCodeGenerator $qr,
    ) {}

    public function renderPdf(Model $document, User $actor, string $orientation = 'portrait'): array
    {
        $docType = $document->getMorphClass();
        $docId = (int) $document->getKey();
        $branchIdAttr = $document->getAttribute('branch_id');
        $branchId = is_numeric($branchIdAttr) ? (int) $branchIdAttr : null;

        /** @var PrintLog|null $firstLog */
        $firstLog = PrintLog::query()
            ->where('document_type', $docType)
            ->where('document_id', $docId)
            ->orderBy('copy_number')
            ->first();

        $maxCopy = (int) (PrintLog::query()
            ->where('document_type', $docType)
            ->where('document_id', $docId)
            ->max('copy_number') ?? 0);

        $copyNumber = $maxCopy + 1;
        $isCopy = $copyNumber > 1;

        // Posted documents print from frozen data so a reprint never changes
        $payload = ($firstLog !== null && is_array($firstLog->frozen_payload))
            ? $firstLog->frozen_payload
            : $document->toPrintData();

        $branchName = 'Head Office';
        if ($branchId !== null) {
            $b = DB::table('branches')->where('id', $branchId)->value('name');
            if (is_string($b) && $b !== '') {
                $branchName = $b;
            }
        }

        $docNo = (string) ($payload['document_no'] ?? $payload['invoice_no'] ?? $payload['po_no'] ?? $payload['grn_no'] ?? $payload['wo_no'] ?? $payload['number'] ?? ('#'.$docId));
        $docTitle = (string) ($payload['title'] ?? class_basename($document));
        $docDate = (string) ($payload['date'] ?? $payload['posted_at'] ?? now()->toDateString());
        $deepLink = url('/admin/documents/'.Str::slug(class_basename($document)).'/'.$docId);

        $printedAt = now();

        /** @var PrintLog $log */
        $log = PrintLog::query()->create([
            'branch_id' => $branchId,
            'document_type' => $docType,
            'document_id' => $docId,
            'user_id' => $actor->id,
            'printed_at' => $printedAt,
            'copy_number' => $copyNumber,
            'frozen_payload' => $firstLog === null ? $payload : null,
        ]);

        $viewData = [
            'data' => $payload,
            'companyName' => 'Haji Buno OCCD',
            'branchName' => $branchName,
            'documentTitle' => $docTitle,
            'documentNumber' => $docNo,
            'documentDate' => $docDate,
            'qrDataUri' => $this->qr->toDataUri($deepLink),
            'deepLink' => $deepLink,
            'printedBy' => $actor->name,
            'printedAt' => $printedAt->format('Y-m-d H:i'),
            'copyNumber' => $copyNumber,
            'isCopy' => $isCopy,
        ];

        $template = $document->printTemplate();
        $resolvedView = View::exists($template)
            ? $template
            : (View::exists('documents::'.$template) ? 'documents::'.$template : 'documents::generic');

        $html = view($resolvedView, $viewData)->render();
        $paperOrientation = $orientation === 'landscape' ? 'landscape' : 'portrait';
        $pdfBytes = Pdf::loadHTML($html)->setPaper('a4', $paperOrientation)->output();

        $filename = sprintf('%s-%s%s.pdf', Str::slug($docTitle), Str::slug($docNo), $isCopy ? '-copy-'.$copyNumber : '');

        return [
            'pdf' => $pdfBytes,
            'html' => $html,
            'copy_number' => $copyNumber,
            'is_copy' => $isCopy,
            'filename' => $filename,
            'print_log_id' => $log->id,
        ];
    }

    public function printCount(Model $document): int
    {
        return PrintLog::query()
            ->where('document_type', $document->getMorphClass())
            ->where('document_id', (int) $document->getKey())
            ->count();
    }
}
