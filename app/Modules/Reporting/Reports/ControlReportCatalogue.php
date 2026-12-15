<?php

namespace App\Modules\Reporting\Reports;

use App\Modules\Reporting\Contracts\ReportRegistryContract;
use App\Modules\Reporting\DTOs\ReportColumn;
use App\Modules\Reporting\DTOs\ReportFilters;
use Illuminate\Support\Facades\DB;

class ControlReportCatalogue
{
    public static function register(ReportRegistryContract $registry): void
    {
        // 1. SoD refusals log
        $registry->register(new QueryReportDefinition(
            key: 'control.sod_refusals',
            title: 'Separation-of-Duties Refusals Log',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('action', 'Action'),
                new ReportColumn('auditable_type', 'Document'),
                new ReportColumn('created_at', 'Timestamp', 'date'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('audit_logs')->where('action', 'sod_refused')->orderByDesc('id')->limit(500);
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'action' => (string) $r->action,
                    'auditable_type' => (string) ($r->auditable_type ?? ''),
                    'created_at' => (string) ($r->created_at ?? ''),
                ])->all();
            },
        ));

        // 2. Deviation log
        $registry->register(new QueryReportDefinition(
            key: 'control.deviation_log',
            title: 'Deviation Log',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('process', 'Process'),
                new ReportColumn('status', 'Status'),
                new ReportColumn('reason', 'Reason'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('deviation_logs')->orderByDesc('id')->limit(500);
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'process' => (string) $r->process,
                    'status' => (string) $r->status,
                    'reason' => (string) $r->reason,
                ])->all();
            },
        ));

        // 3. Audit trail extract
        $registry->register(new QueryReportDefinition(
            key: 'control.audit_trail',
            title: 'Audit Trail Extract',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('action', 'Action'),
                new ReportColumn('auditable_type', 'Entity'),
                new ReportColumn('created_at', 'Timestamp', 'date'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('audit_logs')->orderByDesc('id')->limit(500);
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'action' => (string) $r->action,
                    'auditable_type' => (string) ($r->auditable_type ?? ''),
                    'created_at' => (string) ($r->created_at ?? ''),
                ])->all();
            },
        ));

        // 4. Document-number gaps
        $registry->register(new QueryReportDefinition(
            key: 'control.document_number_gaps',
            title: 'Document Number Sequence Gaps',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('prefix', 'Prefix'),
                new ReportColumn('year', 'Year', 'integer'),
                new ReportColumn('last_number', 'Last Number', 'integer'),
                new ReportColumn('issued_count', 'Issued Count', 'integer'),
                new ReportColumn('gap_count', 'Gaps', 'integer'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('document_sequences');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static function (object $seq): array {
                    $issued = DB::table('document_numbers')
                        ->where('branch_id', $seq->branch_id)
                        ->where('prefix', $seq->prefix)
                        ->where('year', $seq->year)
                        ->count();

                    return [
                        'prefix' => (string) $seq->prefix,
                        'year' => (int) $seq->year,
                        'last_number' => (int) $seq->last_number,
                        'issued_count' => $issued,
                        'gap_count' => max(0, (int) $seq->last_number - $issued),
                    ];
                })->all();
            },
        ));

        // 5. Late entries (posted > 24h after document date)
        $registry->register(new QueryReportDefinition(
            key: 'control.late_entries',
            title: 'Late Entries (> 24h Posting Delay)',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('journal_no', 'Journal No'),
                new ReportColumn('date', 'Document Date', 'date'),
                new ReportColumn('posted_at', 'Posted At', 'date'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('journals')
                    ->where('status', 'posted')
                    ->whereNotNull('posted_at')
                    ->orderByDesc('id')
                    ->limit(500);
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()
                    ->filter(static fn (object $r): bool => strtotime((string) $r->posted_at) - strtotime((string) $r->date) > 86400)
                    ->map(static fn (object $r): array => [
                        'journal_no' => (string) $r->journal_no,
                        'date' => (string) $r->date,
                        'posted_at' => (string) $r->posted_at,
                    ])->values()->all();
            },
        ));
    }
}
