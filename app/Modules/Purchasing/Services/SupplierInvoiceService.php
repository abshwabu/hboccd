<?php

namespace App\Modules\Purchasing\Services;

use App\Models\User;
use App\Modules\Catalog\Contracts\SupplierInvoiceCalculatorContract;
use App\Modules\Catalog\DTOs\SupplierInvoiceLineInput;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\DocumentNumberContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Core\Services\WorkflowNotificationService;
use App\Modules\Purchasing\Contracts\SupplierInvoiceServiceContract;
use App\Modules\Purchasing\Contracts\ThreeWayMatcherContract;
use App\Modules\Purchasing\Events\SupplierInvoiceRegistered;
use App\Modules\Purchasing\Models\SupplierInvoice;
use App\Modules\Purchasing\Models\SupplierInvoiceLine;
use App\Modules\Purchasing\Models\SupplierLedgerEntry;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SupplierInvoiceService implements SupplierInvoiceServiceContract
{
    public function __construct(
        private readonly SupplierInvoiceCalculatorContract $calculator,
        private readonly DocumentNumberContract $numbers,
        private readonly SettingsContract $settings,
        private readonly AccessServiceContract $access,
        private readonly ThreeWayMatcherContract $matcher,
    ) {}

    public function register(array $header, array $lines, User $user): SupplierInvoice
    {
        $branchId = $header['branch_id'];

        if (! $this->access->can($user, 'purchasing.bottler_invoices.create', $branchId)) {
            throw new AuthorizationException('You do not have permission to register supplier invoices.');
        }

        if ($lines === []) {
            throw new InvalidArgumentException('A supplier invoice must have at least one line.');
        }

        return DB::transaction(function () use ($header, $lines, $user, $branchId): SupplierInvoice {
            $invoiceNo = $this->numbers->next('bottler_invoice', $branchId);

            /** @var SupplierInvoice $invoice */
            $invoice = SupplierInvoice::withoutGlobalScopes()->create([
                'branch_id' => $branchId,
                'invoice_no' => $invoiceNo,
                'supplier_id' => $header['supplier_id'],
                'po_id' => $header['po_id'] ?? null,
                'invoice_date' => $header['invoice_date'],
                'supplier_invoice_no' => $header['supplier_invoice_no'],
                'delivery_note_no' => $header['delivery_note_no'] ?? null,
                'load_number' => $header['load_number'] ?? null,
                'withholding_invoice_no' => $header['withholding_invoice_no'] ?? null,
                'payment_method' => $header['payment_method'] ?? 'bank',
                'bank_refs' => $header['bank_refs'] ?? null,
                'bottler_totals' => $header['bottler_totals'] ?? null,
                'status' => SupplierInvoice::STATUS_REGISTERED,
                'registered_by' => $user->id,
                'notes' => $header['notes'] ?? null,
            ]);

            foreach ($lines as $line) {
                SupplierInvoiceLine::query()->create([
                    'supplier_invoice_id' => $invoice->id,
                    'product_id' => $line['product_id'],
                    'qty_cases' => $line['qty_cases'],
                    'unit_price' => $line['unit_price'] ?? null,
                    'service_charge_per_case' => $line['service_charge_per_case'] ?? null,
                    'bottler_line_total' => $line['bottler_line_total'] ?? null,
                ]);
            }

            $invoice = $this->recompute($invoice);

            // Append invoice credit (gross G) to append-only supplier_ledger
            if (Rounding::money($invoice->total_g)->isPositive()) {
                SupplierLedgerEntry::withoutGlobalScopes()->create([
                    'branch_id' => $invoice->branch_id,
                    'supplier_id' => $invoice->supplier_id,
                    'entry_type' => SupplierLedgerEntry::TYPE_INVOICE,
                    'entry_date' => $invoice->invoice_date->toDateString(),
                    'debit' => '0.00',
                    'credit' => $invoice->total_g,
                    'reference_type' => $invoice->getMorphClass(),
                    'reference_id' => $invoice->id,
                    'reference_no' => $invoice->supplier_invoice_no,
                    'user_id' => $user->id,
                    'notes' => "Bottler invoice {$invoice->supplier_invoice_no}",
                ]);
            }

            SupplierInvoiceRegistered::dispatch(
                $invoice->branch_id,
                $user->id,
                $invoice->id,
                $invoice->invoice_no,
                $invoice->supplier_invoice_no,
                $invoice->total_g,
                $invoice->total_i,
            );

            return $invoice;
        });
    }

    public function recompute(SupplierInvoice $invoice): SupplierInvoice
    {
        $invoice->load('lines');
        if ($invoice->lines->isEmpty()) {
            return $invoice;
        }

        $inputs = [];
        foreach ($invoice->lines as $line) {
            $inputs[] = new SupplierInvoiceLineInput(
                product: $line->product_id,
                qtyCases: $line->qty_cases,
                unitPrice: $line->unit_price,
                bottlerLineTotal: $line->bottler_line_total,
                serviceChargePerCase: $line->service_charge_per_case,
            );
        }

        $calcResult = $this->calculator->calculate($inputs, [
            'date' => $invoice->invoice_date->toDateString(),
            'bottler_totals' => $invoice->bottler_totals ?? [],
        ]);

        $maxDiff = BigDecimal::of('0.00');

        foreach ($invoice->lines as $idx => $line) {
            $computedLine = $calcResult->lines[$idx];
            $line->forceFill([
                'unit_price' => (string) $computedLine->unitPrice,
                'service_charge_per_case' => (string) $computedLine->serviceChargePerCase,
                'recomputed_line_total' => (string) $computedLine->recomputedLineTotal,
                'line_total' => (string) $computedLine->lineTotal,
                'line_total_difference' => (string) $computedLine->lineTotalDifference,
                'excise_amount' => (string) $computedLine->exciseAmount,
                'service_charge_amount' => (string) $computedLine->serviceChargeAmount,
            ])->save();

            $absLineDiff = $computedLine->lineTotalDifference->abs();
            if ($absLineDiff->isGreaterThan($maxDiff)) {
                $maxDiff = $absLineDiff;
            }
        }

        $diffStrings = [];
        foreach ($calcResult->differences as $key => $diffVal) {
            $diffStrings[$key] = (string) $diffVal;
            $absDiff = $diffVal->abs();
            if ($absDiff->isGreaterThan($maxDiff)) {
                $maxDiff = $absDiff;
            }
        }

        $tolerance = $this->resolvePriceTolerance($invoice->branch_id);
        $requiresAck = $maxDiff->isGreaterThan($tolerance);

        $invoice->forceFill([
            'total_a' => (string) $calcResult->a,
            'total_b' => (string) $calcResult->b,
            'total_c' => (string) $calcResult->c,
            'total_d' => (string) $calcResult->d,
            'total_e' => (string) $calcResult->e,
            'total_f' => (string) $calcResult->f,
            'total_g' => (string) $calcResult->g,
            'total_h' => (string) $calcResult->h,
            'total_i' => (string) $calcResult->payable,
            'computed_differences' => $diffStrings,
            'max_difference_amount' => (string) Rounding::money($maxDiff),
            'requires_difference_ack' => $requiresAck,
        ])->save();

        return $invoice->refresh()->load('lines');
    }

    public function acknowledgeDifference(SupplierInvoice $invoice, string $reason, User $financeUser): SupplierInvoice
    {
        if (! $this->access->can($financeUser, 'purchasing.bottler_invoices.edit', $invoice->branch_id)
            && ! $this->access->can($financeUser, 'purchasing.bottler_invoices.approve', $invoice->branch_id)) {
            throw new AuthorizationException('You do not have permission to acknowledge supplier invoice price differences.');
        }

        $trimmed = trim($reason);
        if ($trimmed === '') {
            throw new InvalidArgumentException('A reason is required to acknowledge a supplier invoice difference.');
        }

        $invoice->forceFill([
            'difference_acknowledged_by' => $financeUser->id,
            'difference_acknowledged_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
            'difference_ack_reason' => $trimmed,
        ])->save();

        return $invoice->refresh();
    }

    public function approve(SupplierInvoice $invoice, User $approver): SupplierInvoice
    {
        if (! in_array($invoice->status, [SupplierInvoice::STATUS_REGISTERED, SupplierInvoice::STATUS_MATCHED], true)) {
            throw new DomainException("Cannot approve supplier invoice in status [{$invoice->status}].");
        }

        if (! $this->access->can($approver, 'purchasing.bottler_invoices.approve', $invoice->branch_id)) {
            throw new AuthorizationException('You do not have permission to approve supplier invoices.');
        }

        if ($invoice->hasUnacknowledgedDifference()) {
            throw new DomainException(
                "Supplier invoice [{$invoice->supplier_invoice_no}] has a difference of {$invoice->max_difference_amount} ETB above tolerance and must be acknowledged by Finance with a reason before approval."
            );
        }

        if ($invoice->po_id !== null) {
            $matchResult = $this->matcher->evaluate($invoice);
            if ($matchResult->hasUnresolvedMismatch) {
                throw new DomainException(
                    "Supplier invoice [{$invoice->supplier_invoice_no}] has unresolved 3-way match discrepancies and cannot be approved until closed by a claim or credit note."
                );
            }
        }

        $invoice->forceFill([
            'status' => SupplierInvoice::STATUS_APPROVED,
            'approved_by' => $approver->id,
            'approved_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
        ])->save();

        $approved = $invoice->refresh();

        app(WorkflowNotificationService::class)->notifyRoles(
            branchId: $approved->branch_id,
            roleNames: WorkflowNotificationService::FINANCE_AND_ADMIN_ROLES,
            title: "Invoice Approved — Ready to Pay: {$approved->supplier_invoice_no}",
            body: "Bottler invoice {$approved->supplier_invoice_no} (Net Payable ETB {$approved->total_i}, WHT ETB {$approved->total_h}) is approved. Continue to create the Supplier Payment.",
            actionLabel: 'Create Supplier Payment',
            actionUrl: url('/admin/supplier-payments/create').'?'.http_build_query(['supplier_invoice_id' => $approved->id]),
            excludeUserId: null,
            color: 'success',
        );

        return $approved;
    }

    private function resolvePriceTolerance(int $branchId): BigDecimal
    {
        try {
            $val = $this->settings->get('tolerance_price_difference', $branchId);
            if ($val !== null && (is_int($val) || is_string($val))) {
                return Rounding::money($val);
            }
        } catch (InvalidArgumentException) {
            // Fall through to default
        }

        return BigDecimal::of('0.01');
    }
}
