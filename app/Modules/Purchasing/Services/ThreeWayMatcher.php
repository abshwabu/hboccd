<?php

namespace App\Modules\Purchasing\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\SeparationOfDutiesContract;
use App\Modules\Core\Contracts\SodActions;
use App\Modules\Purchasing\Contracts\GoodsReceivedLookup;
use App\Modules\Purchasing\Contracts\ThreeWayMatcherContract;
use App\Modules\Purchasing\DTOs\ThreeWayMatchResultDTO;
use App\Modules\Purchasing\Models\Claim;
use App\Modules\Purchasing\Models\CreditNote;
use App\Modules\Purchasing\Models\SupplierInvoice;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class ThreeWayMatcher implements ThreeWayMatcherContract
{
    public function __construct(
        private readonly GoodsReceivedLookup $grnLookup,
        private readonly AccessServiceContract $access,
        private readonly SeparationOfDutiesContract $sod,
    ) {}

    public function evaluate(SupplierInvoice $invoice): ThreeWayMatchResultDTO
    {
        $invoice->loadMissing('lines');

        /** @var array<int, int> $poQtyByProduct */
        $poQtyByProduct = [];
        /** @var array<int, int> $grnQtyByProduct */
        $grnQtyByProduct = [];

        if ($invoice->po_id !== null) {
            $poLines = DB::table('purchase_order_lines')
                ->where('purchase_order_id', $invoice->po_id)
                ->get(['product_id', 'qty_cases', 'confirmed_cases']);

            foreach ($poLines as $pl) {
                $pId = (int) $pl->product_id;
                $qty = $pl->confirmed_cases !== null ? (int) $pl->confirmed_cases : (int) $pl->qty_cases;
                $poQtyByProduct[$pId] = ($poQtyByProduct[$pId] ?? 0) + $qty;
            }

            $grnQtyByProduct = $this->grnLookup->acceptedQuantities($invoice->po_id);
        }

        /** @var array<int, int> $invQtyByProduct */
        $invQtyByProduct = [];
        foreach ($invoice->lines as $line) {
            $invQtyByProduct[$line->product_id] = ($invQtyByProduct[$line->product_id] ?? 0) + $line->qty_cases;
        }

        $allProductIds = array_values(array_unique(array_merge(
            array_keys($poQtyByProduct),
            array_keys($grnQtyByProduct),
            array_keys($invQtyByProduct),
        )));

        $hasAppliedCreditNote = CreditNote::withoutGlobalScopes()
            ->where('applied_to_invoice_id', $invoice->id)
            ->exists();

        $results = [];
        $hasUnresolved = false;

        foreach ($allProductIds as $productId) {
            $poCases = $poQtyByProduct[$productId] ?? 0;
            $grnCases = $grnQtyByProduct[$productId] ?? 0;
            $invCases = $invQtyByProduct[$productId] ?? 0;

            // Compare invoiced against GRN accepted (and PO when GRN exists)
            $variance = $grnQtyByProduct !== []
                ? $invCases - $grnCases
                : ($invoice->po_id !== null ? $invCases - $poCases : 0);

            $covered = true;
            if ($variance !== 0) {
                $hasClaim = Claim::withoutGlobalScopes()
                    ->where('branch_id', $invoice->branch_id)
                    ->where('status', '!=', Claim::STATUS_REJECTED)
                    ->where(static function ($q) use ($invoice): void {
                        $q->where('supplier_invoice_id', $invoice->id);
                        if ($invoice->po_id !== null) {
                            $q->orWhere('po_id', $invoice->po_id);
                        }
                    })
                    ->where(static function ($q) use ($productId): void {
                        $q->whereNull('product_id')->orWhere('product_id', $productId);
                    })
                    ->exists();

                $covered = $hasClaim || $hasAppliedCreditNote;
                if (! $covered) {
                    $hasUnresolved = true;
                }
            }

            $results[] = [
                'product_id' => $productId,
                'po_cases' => $poCases,
                'grn_accepted_cases' => $grnCases,
                'invoiced_cases' => $invCases,
                'variance_cases' => $variance,
                'covered_by_claim_or_credit' => $covered,
            ];
        }

        return new ThreeWayMatchResultDTO(
            supplierInvoiceId: $invoice->id,
            isMatched: ! $hasUnresolved,
            hasUnresolvedMismatch: $hasUnresolved,
            lines: $results,
        );
    }

    public function match(SupplierInvoice $invoice, User $matcher): ThreeWayMatchResultDTO
    {
        if (! $this->access->can($matcher, 'purchasing.bottler_invoices.edit', $invoice->branch_id)
            && ! $this->access->can($matcher, 'purchasing.bottler_invoices.approve', $invoice->branch_id)) {
            throw new AuthorizationException('You do not have permission to match supplier invoices.');
        }

        // SoD Rule 3: receiver cannot match the supplier invoice
        $chainKey = $invoice->po_id !== null ? "po:{$invoice->po_id}" : "supplier_invoice:{$invoice->id}";
        $this->sod->assertAndRecord($matcher, SodActions::SUPPLIER_INVOICE_MATCH, $chainKey, $invoice);

        $result = $this->evaluate($invoice);

        if ($result->hasUnresolvedMismatch) {
            throw new DomainException(
                "Three-way match failed for invoice [{$invoice->supplier_invoice_no}]: unresolved quantity mismatch(es) must be closed by a claim or credit note."
            );
        }

        $invoice->forceFill(['status' => SupplierInvoice::STATUS_MATCHED])->save();

        return $result;
    }
}
