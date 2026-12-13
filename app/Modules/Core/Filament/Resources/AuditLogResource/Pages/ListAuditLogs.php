<?php

namespace App\Modules\Core\Filament\Resources\AuditLogResource\Pages;

use App\Modules\Core\Filament\Resources\AuditLogResource;
use App\Modules\Core\Models\AuditLog;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListAuditLogs extends ListRecords
{
    protected static string $resource = AuditLogResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('exportCsv')
                ->label('Export CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->action(fn (): StreamedResponse => $this->exportCsv()),
        ];
    }

    public function exportCsv(): StreamedResponse
    {
        $rows = AuditLog::query()
            ->with(['branch', 'user'])
            ->orderByDesc('occurred_at')
            ->get();

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            fputcsv($out, ['ID', 'Occurred At', 'Branch', 'User', 'Action', 'Model', 'Record ID', 'IP', 'Late Entry', 'Late Reason', 'Manual No']);

            foreach ($rows as $row) {
                fputcsv($out, [
                    $row->id,
                    $row->occurred_at->toIso8601String(),
                    $row->branch->code ?? 'Global',
                    $row->user->name ?? 'System',
                    $row->action,
                    $row->auditable_type,
                    $row->auditable_id,
                    $row->ip ?? '',
                    $row->is_late_entry ? 'yes' : 'no',
                    $row->late_entry_reason ?? '',
                    $row->manual_document_no ?? '',
                ]);
            }

            fclose($out);
        }, 'audit-logs.csv', ['Content-Type' => 'text/csv']);
    }
}
