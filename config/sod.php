<?php

use App\Modules\Core\Contracts\SodActions;

return [
    /*
    |--------------------------------------------------------------------------
    | Forbidden Same-User Action Pairs (Rules 1–10, No Manager Override)
    |--------------------------------------------------------------------------
    |
    | Keyed by the attempted action_key -> map of conflicting prior action_keys
    | performed by the same user on the same chain_key.
    |
    */
    'forbidden_pairs' => [
        // Rule 1: PO preparer cannot check or approve; checker and approver differ.
        SodActions::PO_CHECK => [
            SodActions::PO_PREPARE => [
                'rule' => 1,
                'message' => 'SoD Rule 1: The PO preparer cannot check the same purchase order.',
            ],
        ],
        SodActions::PO_APPROVE => [
            SodActions::PO_PREPARE => [
                'rule' => 1,
                'message' => 'SoD Rule 1: The PO preparer cannot approve the same purchase order.',
            ],
            SodActions::PO_CHECK => [
                'rule' => 1,
                'message' => 'SoD Rule 1: The PO checker and approver must be different users.',
            ],
        ],

        // Rule 2: PO preparer cannot create its GRN (unordered receipt exception handled in service).
        SodActions::GRN_CREATE => [
            SodActions::PO_PREPARE => [
                'rule' => 2,
                'message' => 'SoD Rule 2: The PO preparer cannot create its GRN (except an unordered receipt approved by the General Manager).',
            ],
        ],

        // Rule 3: Receiver cannot match or pay the supplier invoice.
        SodActions::SUPPLIER_INVOICE_MATCH => [
            SodActions::GRN_CREATE => [
                'rule' => 3,
                'message' => 'SoD Rule 3: The receiver who created the GRN cannot match the supplier invoice.',
            ],
            SodActions::GRN_POST => [
                'rule' => 3,
                'message' => 'SoD Rule 3: The receiver who posted the GRN cannot match the supplier invoice.',
            ],
        ],
        SodActions::SUPPLIER_INVOICE_PAY => [
            SodActions::GRN_CREATE => [
                'rule' => 3,
                'message' => 'SoD Rule 3: The receiver who created the GRN cannot pay the supplier invoice.',
            ],
            SodActions::GRN_POST => [
                'rule' => 3,
                'message' => 'SoD Rule 3: The receiver who posted the GRN cannot pay the supplier invoice.',
            ],
        ],

        // Rule 4: Payment creator cannot approve it.
        SodActions::PAYMENT_APPROVE => [
            SodActions::PAYMENT_CREATE => [
                'rule' => 4,
                'message' => 'SoD Rule 4: The payment creator cannot approve the same payment.',
            ],
        ],

        // Rule 5: Picker cannot verify their own pick.
        SodActions::PICK_VERIFY => [
            SodActions::PICK_PERFORM => [
                'rule' => 5,
                'message' => 'SoD Rule 5: The picker cannot verify their own pick.',
            ],
        ],

        // Rule 6: Counter cannot see system quantity or post adjustment; requester, approver, poster differ.
        SodActions::COUNT_VIEW_SYSTEM_QTY => [
            SodActions::COUNT_PERFORM => [
                'rule' => 6,
                'message' => 'SoD Rule 6: A blind stock counter cannot view system quantities for the same count.',
            ],
        ],
        SodActions::ADJUSTMENT_APPROVE => [
            SodActions::ADJUSTMENT_REQUEST => [
                'rule' => 6,
                'message' => 'SoD Rule 6: The stock adjustment requester cannot approve it.',
            ],
        ],
        SodActions::ADJUSTMENT_POST => [
            SodActions::COUNT_PERFORM => [
                'rule' => 6,
                'message' => 'SoD Rule 6: The stock counter cannot post the resulting adjustment.',
            ],
            SodActions::ADJUSTMENT_REQUEST => [
                'rule' => 6,
                'message' => 'SoD Rule 6: The stock adjustment requester cannot post it.',
            ],
            SodActions::ADJUSTMENT_APPROVE => [
                'rule' => 6,
                'message' => 'SoD Rule 6: The stock adjustment approver cannot post it.',
            ],
        ],

        // Rule 7: Cash collector cannot reconcile; cashier cannot close the day alone.
        SodActions::CASH_RECONCILE => [
            SodActions::CASH_COLLECT => [
                'rule' => 7,
                'message' => 'SoD Rule 7: The cash collector cannot reconcile the cash they collected.',
            ],
        ],
        SodActions::DAY_CLOSE_VERIFY => [
            SodActions::DAY_CLOSE_INITIATE => [
                'rule' => 7,
                'message' => 'SoD Rule 7: The cashier cannot close the day alone; a different verifier is required.',
            ],
        ],

        // Rule 8: Salesman cannot sign as storekeeper or cashier on their own settlement.
        SodActions::SETTLEMENT_STOREKEEPER_SIGN => [
            SodActions::SETTLEMENT_SALESMAN_SIGN => [
                'rule' => 8,
                'message' => 'SoD Rule 8: A salesman cannot sign as storekeeper on their own van settlement.',
            ],
        ],
        SodActions::SETTLEMENT_CASHIER_SIGN => [
            SodActions::SETTLEMENT_SALESMAN_SIGN => [
                'rule' => 8,
                'message' => 'SoD Rule 8: A salesman cannot sign as cashier on their own van settlement.',
            ],
        ],

        // Rule 9: Creator of a void or reversal cannot approve it.
        SodActions::REVERSAL_APPROVE => [
            SodActions::REVERSAL_CREATE => [
                'rule' => 9,
                'message' => 'SoD Rule 9: The creator of a void or reversal cannot approve it.',
            ],
        ],

        // Rule 10: Proposer of a price or credit-limit change cannot approve it.
        SodActions::PRICE_CHANGE_APPROVE => [
            SodActions::PRICE_CHANGE_PROPOSE => [
                'rule' => 10,
                'message' => 'SoD Rule 10: The proposer of a price change cannot approve it.',
            ],
        ],
        SodActions::CREDIT_LIMIT_APPROVE => [
            SodActions::CREDIT_LIMIT_PROPOSE => [
                'rule' => 10,
                'message' => 'SoD Rule 10: The proposer of a credit-limit change cannot approve it.',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Forbidden Role Restrictions (Rule 3: Finance cannot post GRN / stock)
    |--------------------------------------------------------------------------
    */
    'forbidden_roles' => [
        SodActions::GRN_POST => [
            'roles' => ['Finance/Accountant'],
            'rule' => 3,
            'message' => 'SoD Rule 3: Finance/Accountant cannot post a GRN.',
        ],
        SodActions::STOCK_MOVEMENT_POST => [
            'roles' => ['Finance/Accountant'],
            'rule' => 3,
            'message' => 'SoD Rule 3: Finance/Accountant cannot post a stock movement.',
        ],
    ],
];
