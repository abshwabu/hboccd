<?php

namespace App\Modules\Core\Database\Seeders;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\DocumentSequence;
use Illuminate\Database\Seeder;

class DocumentSequenceSeeder extends Seeder
{
    /**
     * Default document sequence definitions per branch.
     *
     * @var array<string, string>
     */
    public const array DEFAULT_TYPES = [
        'purchase_order' => 'PO',
        'bottler_invoice' => 'BI',
        'gate_log' => 'GTL',
        'goods_receipt' => 'GRN',
        'sales_order' => 'SO',
        'sales_invoice' => 'INV',
        'credit_note' => 'CN',
        'customer_return' => 'RET',
        'receipt' => 'RCP',
        'van_load' => 'VL',
        'van_settlement' => 'VS',
        'empties_return' => 'EMP',
        'stock_transfer' => 'TRF',
        'stock_count' => 'CNT',
        'journal_entry' => 'JE',
        'opening_balance' => 'OPB',
    ];

    public function run(): void
    {
        $branches = Branch::query()->get();

        foreach ($branches as $branch) {
            foreach (self::DEFAULT_TYPES as $type => $prefix) {
                DocumentSequence::query()->firstOrCreate(
                    [
                        'branch_id' => $branch->id,
                        'type' => $type,
                    ],
                    [
                        'prefix' => $prefix,
                        'next_number' => 1,
                        'padding' => 6,
                    ],
                );
            }
        }
    }
}
