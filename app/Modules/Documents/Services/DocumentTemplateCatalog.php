<?php

namespace App\Modules\Documents\Services;

class DocumentTemplateCatalog
{
    /**
     * All 26 printable form templates mapped by key => [view, orientation].
     *
     * @return array<string, array{view: string, orientation: 'portrait'|'landscape'}>
     */
    public static function all(): array
    {
        return [
            'purchase_order' => ['view' => 'documents::templates.purchase-order', 'orientation' => 'portrait'],
            'goods_receipt_note' => ['view' => 'documents::templates.goods-receipt-note', 'orientation' => 'landscape'],
            'gate_log' => ['view' => 'documents::templates.gate-log', 'orientation' => 'landscape'],
            'gate_pass' => ['view' => 'documents::templates.gate-pass', 'orientation' => 'portrait'],
            'supplier_claim' => ['view' => 'documents::templates.supplier-claim', 'orientation' => 'portrait'],
            'supplier_credit_note_register' => ['view' => 'documents::templates.supplier-credit-note-register', 'orientation' => 'landscape'],
            'empties_receipt' => ['view' => 'documents::templates.empties-receipt', 'orientation' => 'portrait'],
            'stock_count_sheet' => ['view' => 'documents::templates.stock-count-sheet', 'orientation' => 'portrait'],
            'count_variance_sheet' => ['view' => 'documents::templates.count-variance-sheet', 'orientation' => 'landscape'],
            'stock_adjustment_request' => ['view' => 'documents::templates.stock-adjustment-request', 'orientation' => 'portrait'],
            'destruction_certificate' => ['view' => 'documents::templates.destruction-certificate', 'orientation' => 'portrait'],
            'quarantine_decision' => ['view' => 'documents::templates.quarantine-decision', 'orientation' => 'portrait'],
            'pick_list' => ['view' => 'documents::templates.pick-list', 'orientation' => 'portrait'],
            'dispatch_sheet' => ['view' => 'documents::templates.dispatch-sheet', 'orientation' => 'landscape'],
            'delivery_note' => ['view' => 'documents::templates.delivery-note', 'orientation' => 'portrait'],
            'customer_invoice' => ['view' => 'documents::templates.customer-invoice', 'orientation' => 'portrait'],
            'customer_statement' => ['view' => 'documents::templates.customer-statement', 'orientation' => 'portrait'],
            'empties_return_slip' => ['view' => 'documents::templates.empties-return-slip', 'orientation' => 'portrait'],
            'stock_transfer' => ['view' => 'documents::templates.stock-transfer', 'orientation' => 'portrait'],
            'van_settlement' => ['view' => 'documents::templates.van-settlement', 'orientation' => 'landscape'],
            'depot_day_closing' => ['view' => 'documents::templates.depot-day-closing', 'orientation' => 'portrait'],
            'payment_voucher' => ['view' => 'documents::templates.payment-voucher', 'orientation' => 'portrait'],
            'cheque_register' => ['view' => 'documents::templates.cheque-register', 'orientation' => 'landscape'],
            'payslip' => ['view' => 'documents::templates.payslip', 'orientation' => 'portrait'],
            'payroll_register' => ['view' => 'documents::templates.payroll-register', 'orientation' => 'landscape'],
            'vehicle_inspection' => ['view' => 'documents::templates.vehicle-inspection', 'orientation' => 'portrait'],
        ];
    }
}
