<?php

namespace App\Modules\Receiving\Contracts;

use App\Models\User;
use App\Modules\Receiving\Models\GoodsReceipt;
use App\Modules\Receiving\Models\GoodsReceiptLine;
use Illuminate\Http\UploadedFile;

interface GoodsReceiptServiceContract
{
    /**
     * Create a draft GRN linked to an admitted/offloading gate log.
     *
     * @param  array{
     *     branch_id: int,
     *     gate_log_id: int,
     *     po_id?: int|null,
     *     supplier_id?: int|null,
     *     received_at?: string|null,
     *     is_unordered?: bool,
     *     deviation_id?: int|null,
     *     delivery_note_quantities?: array<int, int>,
     *     lines?: list<array{product_id: int, delivery_note_qty?: int}>,
     *     client_uuid?: string|null,
     *     notes?: string|null,
     * }  $data
     */
    public function createDraft(array $data, User $storekeeper): GoodsReceipt;

    /**
     * Blind-count view payload: NEVER exposes ordered_qty or delivery_note_qty.
     *
     * @return array<string, mixed>
     */
    public function blindCountView(GoodsReceipt $grn): array;

    /**
     * Attach a mandatory photo to a GRN line (REC-05).
     */
    public function attachLinePhoto(GoodsReceiptLine $line, UploadedFile $file, User $user): int;

    /**
     * Save the blind physical count, evaluate shelf life, enforce REC-05 photos, and record returnables.
     *
     * @param  list<array{
     *     line_id?: int,
     *     product_id: int,
     *     counted_qty: int,
     *     damaged_qty?: int,
     *     production_date?: string|null,
     *     expiry_date?: string|null,
     *     batch_code?: string|null,
     *     location_id?: int|null,
     *     quality_issue?: string|null,
     *     decision?: string|null,
     *     notes?: string|null,
     *     client_uuid?: string|null,
     * }>  $lines
     * @param  list<array{type: string, product_id?: int|null, qty: int}>  $emptiesReceived
     * @param  list<array{type: string, product_id?: int|null, qty: int}>  $emptiesReturned
     */
    public function recordBlindCount(
        GoodsReceipt $grn,
        array $lines,
        array $emptiesReceived,
        array $emptiesReturned,
        User $storekeeper,
    ): GoodsReceipt;

    /**
     * Server-side comparison endpoint: throws BlindCountNotCompletedException (HTTP 409)
     * until counted_qty is saved. Automatically raises claims for discrepancies and flags
     * supervisor sign-off when variance exceeds tolerance_receiving.
     *
     * @return array<string, mixed>
     */
    public function compare(GoodsReceipt $grn, User $user): array;
}
