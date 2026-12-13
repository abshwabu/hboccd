<?php

namespace App\Modules\Core\Contracts;

/**
 * Canonical Separation-of-Duties (SoD) action keys shared across all modules.
 */
final class SodActions
{
    // Rule 1: Purchase Order prepare / check / approve
    public const string PO_PREPARE = 'po.prepare';

    public const string PO_CHECK = 'po.check';

    public const string PO_APPROVE = 'po.approve';

    // Rule 2 & 3: GRN, stock movement, supplier invoice matching and payment
    public const string GRN_CREATE = 'grn.create';

    public const string GRN_POST = 'grn.post';

    public const string STOCK_MOVEMENT_POST = 'stock.movement.post';

    public const string SUPPLIER_INVOICE_MATCH = 'supplier_invoice.match';

    public const string SUPPLIER_INVOICE_PAY = 'supplier_invoice.pay';

    // Rule 4: Payment creation and approval
    public const string PAYMENT_CREATE = 'payment.create';

    public const string PAYMENT_APPROVE = 'payment.approve';

    // Rule 5: Picking, pick verification, and counting
    public const string PICK_PERFORM = 'pick.perform';

    public const string PICK_VERIFY = 'pick.verify';

    public const string PICK_COUNT = 'pick.count';

    // Rule 6: Stock count and stock adjustments
    public const string COUNT_PERFORM = 'count.perform';

    public const string COUNT_VIEW_SYSTEM_QTY = 'count.view_system_qty';

    public const string ADJUSTMENT_REQUEST = 'adjustment.request';

    public const string ADJUSTMENT_APPROVE = 'adjustment.approve';

    public const string ADJUSTMENT_POST = 'adjustment.post';

    // Rule 7: Cash collection, reconciliation, and day close
    public const string CASH_COLLECT = 'cash.collect';

    public const string CASH_RECONCILE = 'cash.reconcile';

    public const string DAY_CLOSE_INITIATE = 'day_close.initiate';

    public const string DAY_CLOSE_VERIFY = 'day_close.verify';

    // Rule 8: Van settlement signatures
    public const string SETTLEMENT_SALESMAN_SIGN = 'settlement.salesman_sign';

    public const string SETTLEMENT_STOREKEEPER_SIGN = 'settlement.storekeeper_sign';

    public const string SETTLEMENT_CASHIER_SIGN = 'settlement.cashier_sign';

    // Rule 9: Void / reversal creation and approval
    public const string REVERSAL_CREATE = 'reversal.create';

    public const string REVERSAL_APPROVE = 'reversal.approve';

    // Rule 10: Price and credit-limit change proposal and approval
    public const string PRICE_CHANGE_PROPOSE = 'price_change.propose';

    public const string PRICE_CHANGE_APPROVE = 'price_change.approve';

    public const string CREDIT_LIMIT_PROPOSE = 'credit_limit.propose';

    public const string CREDIT_LIMIT_APPROVE = 'credit_limit.approve';
}
