<?php

namespace App\Modules\Purchasing\Contracts;

use App\Models\User;
use App\Modules\Purchasing\Models\SupplierInvoice;

interface SupplierInvoiceServiceContract
{
    /**
     * @param  array{
     *     branch_id: int,
     *     supplier_id: int,
     *     po_id?: int|null,
     *     invoice_date: string,
     *     supplier_invoice_no: string,
     *     delivery_note_no?: string|null,
     *     load_number?: string|null,
     *     withholding_invoice_no?: string|null,
     *     payment_method?: string,
     *     bank_refs?: array<string, mixed>|null,
     *     bottler_totals?: array<string, string>|null,
     *     notes?: string|null,
     * }  $header
     * @param  list<array{
     *     product_id: int,
     *     qty_cases: int,
     *     unit_price?: string|null,
     *     service_charge_per_case?: string|null,
     *     bottler_line_total?: string|null,
     * }>  $lines
     */
    public function register(array $header, array $lines, User $user): SupplierInvoice;

    public function recompute(SupplierInvoice $invoice): SupplierInvoice;

    public function acknowledgeDifference(SupplierInvoice $invoice, string $reason, User $financeUser): SupplierInvoice;

    public function approve(SupplierInvoice $invoice, User $approver): SupplierInvoice;
}
