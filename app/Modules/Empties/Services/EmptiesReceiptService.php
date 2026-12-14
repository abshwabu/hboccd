<?php

namespace App\Modules\Empties\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\DocumentNumberContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Empties\Contracts\EmptiesLedgerServiceContract;
use App\Modules\Empties\Contracts\EmptiesReceiptServiceContract;
use App\Modules\Empties\Models\EmptiesLedgerEntry;
use App\Modules\Empties\Models\EmptiesReceipt;
use App\Modules\Empties\Models\EmptiesReceiptLine;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class EmptiesReceiptService implements EmptiesReceiptServiceContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly DocumentNumberContract $numbers,
        private readonly SettingsContract $settings,
        private readonly EmptiesLedgerServiceContract $ledger,
    ) {}

    public function createDraft(array $header, array $lines, User $clerk): EmptiesReceipt
    {
        $branchId = $header['branch_id'];

        if (! $this->access->can($clerk, 'empties.empties_returns.create', $branchId)) {
            throw new AuthorizationException('You do not have permission to create empties receipts.');
        }

        if (! in_array($header['reference_type'], EmptiesReceipt::REFERENCE_TYPES, true)) {
            throw new InvalidArgumentException("Invalid empties receipt reference_type [{$header['reference_type']}].");
        }

        if ($lines === []) {
            throw new InvalidArgumentException('An empties receipt must have at least one line.');
        }

        $receivedAt = isset($header['received_at']) && trim((string) $header['received_at']) !== ''
            ? CarbonImmutable::parse((string) $header['received_at'], 'Africa/Addis_Ababa')
            : CarbonImmutable::now('Africa/Addis_Ababa');

        $partyId = isset($header['party_id']) ? (int) $header['party_id'] : null;
        $balanceBefore = $partyId !== null
            ? $this->snapshotPartyBalance($branchId, $header['party_type'], $partyId, $receivedAt)
            : null;

        return DB::transaction(function () use ($header, $lines, $clerk, $branchId, $receivedAt, $partyId, $balanceBefore): EmptiesReceipt {
            $receiptNo = $this->numbers->next('empties_return', $branchId);

            /** @var EmptiesReceipt $receipt */
            $receipt = EmptiesReceipt::withoutGlobalScopes()->create([
                'receipt_no' => $receiptNo,
                'branch_id' => $branchId,
                'received_at' => $receivedAt,
                'party_type' => $header['party_type'],
                'party_id' => $partyId,
                'reference_type' => $header['reference_type'],
                'reference_id' => $header['reference_id'] ?? null,
                'route_id' => $header['route_id'] ?? null,
                'vehicle_plate' => isset($header['vehicle_plate']) ? strtoupper(trim((string) $header['vehicle_plate'])) : null,
                'clerk_id' => $clerk->id,
                'status' => EmptiesReceipt::STATUS_DRAFT,
                'sort_completed' => false,
                'total_credit_etb' => '0.00',
                'balance_before' => $balanceBefore,
                'notes' => $header['notes'] ?? null,
            ]);

            foreach ($lines as $line) {
                $itemId = isset($line['returnable_item_id']) ? (int) $line['returnable_item_id'] : null;
                $caseProdId = isset($line['empty_case_product_id']) ? (int) $line['empty_case_product_id'] : null;

                if ($itemId === null && $caseProdId === null) {
                    throw new InvalidArgumentException('Each empties receipt line requires either returnable_item_id or empty_case_product_id.');
                }

                $depositPerUnit = $this->snapshotDepositPerUnit($itemId, $caseProdId, $receivedAt);

                EmptiesReceiptLine::query()->create([
                    'empties_receipt_id' => $receipt->id,
                    'returnable_item_id' => $itemId,
                    'empty_case_product_id' => $caseProdId,
                    'qty_counted_at_source' => max(0, (int) $line['qty_counted_at_source']),
                    'deposit_per_unit' => $depositPerUnit,
                    'line_value' => '0.00',
                    'notes' => $line['notes'] ?? null,
                ]);
            }

            return $receipt->refresh()->load('lines');
        });
    }

    public function recordWarehouseRecountAndSort(
        EmptiesReceipt $receipt,
        array $lines,
        User $clerk,
        ?string $damagedCreditRate = null,
    ): EmptiesReceipt {
        if (! $this->access->can($clerk, 'empties.empties_returns.create', $receipt->branch_id)
            && ! $this->access->can($clerk, 'empties.empties_returns.edit', $receipt->branch_id)) {
            throw new AuthorizationException('You do not have permission to record empties recount and sort.');
        }

        if ($receipt->status === EmptiesReceipt::STATUS_POSTED) {
            throw new DomainException("Empties receipt {$receipt->receipt_no} is already posted.");
        }

        $mode = (string) ($this->settings->get('damaged_empties_credit_mode', $receipt->branch_id) ?? 'none');
        $damagedRate = match ($mode) {
            'full' => BigDecimal::of('1.00'),
            'partial', 'reduced' => BigDecimal::of($damagedCreditRate ?? '0.50'),
            default => BigDecimal::of('0.00'),
        };

        return DB::transaction(function () use ($receipt, $lines, $damagedRate): EmptiesReceipt {
            $receipt->load('lines');
            $totalCredit = BigDecimal::of('0.00');

            foreach ($lines as $input) {
                /** @var EmptiesReceiptLine|null $line */
                $line = $receipt->lines->firstWhere('id', (int) $input['line_id']);
                if ($line === null) {
                    throw new InvalidArgumentException("Empties receipt line #{$input['line_id']} not found.");
                }

                $recounted = max(0, (int) $input['qty_recounted_at_warehouse']);
                $good = max(0, (int) $input['qty_good']);
                $damaged = max(0, (int) ($input['qty_damaged'] ?? 0));
                $foreign = max(0, (int) ($input['qty_foreign'] ?? 0));
                $broken = max(0, (int) ($input['qty_broken'] ?? 0));

                if (($good + $damaged + $foreign + $broken) !== $recounted) {
                    throw new InvalidArgumentException(
                        "Sort split (good {$good} + damaged {$damaged} + foreign {$foreign} + broken {$broken}) must equal warehouse recounted qty ({$recounted})."
                    );
                }

                $diff = $recounted - $line->qty_counted_at_source;
                $unitDeposit = BigDecimal::of($line->deposit_per_unit);

                // Good = 100% deposit; Damaged = mode rate (0%, reduced%, or 100%); Foreign & Broken = rejected (0.00)
                $goodVal = $unitDeposit->multipliedBy($good);
                $damagedVal = $unitDeposit->multipliedBy($damaged)->multipliedBy($damagedRate);
                $lineValue = Rounding::money($goodVal->plus($damagedVal));
                $totalCredit = $totalCredit->plus($lineValue);

                $line->forceFill([
                    'qty_recounted_at_warehouse' => $recounted,
                    'count_difference' => $diff,
                    'qty_good' => $good,
                    'qty_damaged' => $damaged,
                    'qty_foreign' => $foreign,
                    'qty_broken' => $broken,
                    'line_value' => (string) $lineValue,
                    'notes' => isset($input['notes']) && trim((string) $input['notes']) !== '' ? trim((string) $input['notes']) : $line->notes,
                ])->save();
            }

            $receipt->forceFill([
                'status' => EmptiesReceipt::STATUS_COUNTED,
                'sort_completed' => true,
                'total_credit_etb' => (string) Rounding::money($totalCredit),
            ])->save();

            return $receipt->refresh()->load('lines');
        });
    }

    public function post(EmptiesReceipt $receipt, User $poster): EmptiesReceipt
    {
        if (! $this->access->can($poster, 'empties.empties_returns.post', $receipt->branch_id)) {
            throw new AuthorizationException('You do not have permission to post empties receipts.');
        }

        if ($receipt->status === EmptiesReceipt::STATUS_POSTED) {
            throw new DomainException("Empties receipt {$receipt->receipt_no} is already posted.");
        }

        if (! $receipt->sort_completed || $receipt->status !== EmptiesReceipt::STATUS_COUNTED) {
            throw new DomainException('Empties credit cannot be posted until warehouse recount and sort (good, damaged, foreign, broken) is complete.');
        }

        // Empties going to the bottler require joint count & signatures of both parties in document_signoffs
        if ($receipt->reference_type === EmptiesReceipt::REF_TO_BOTTLER) {
            $signedRoles = DB::table('document_signoffs')
                ->where('document_type', $receipt->getMorphClass())
                ->where('document_id', $receipt->id)
                ->where('ticked', true)
                ->pluck('role_label')
                ->all();

            $hasBottlerRep = in_array('driver', $signedRoles, true);
            $hasDepotRep = in_array('storekeeper', $signedRoles, true)
                || in_array('supervisor', $signedRoles, true)
                || in_array('gate_officer', $signedRoles, true);

            if (! $hasBottlerRep || ! $hasDepotRep) {
                throw new DomainException('Empties going to the bottler require a joint count and signatures of both parties (driver + storekeeper/supervisor).');
            }
        }

        return DB::transaction(function () use ($receipt, $poster): EmptiesReceipt {
            $receipt->load('lines');
            $now = CarbonImmutable::now('Africa/Addis_Ababa');

            foreach ($receipt->lines as $line) {
                $conditions = [
                    EmptiesLedgerEntry::CONDITION_GOOD => $line->qty_good,
                    EmptiesLedgerEntry::CONDITION_DAMAGED => $line->qty_damaged,
                ];

                foreach ($conditions as $condition => $qty) {
                    if ($qty <= 0) {
                        continue;
                    }

                    // Determine sign for depot warehouse and counterparty ledger
                    $warehouseDelta = $receipt->reference_type === EmptiesReceipt::REF_TO_BOTTLER ? -$qty : $qty;
                    $partyDelta = match ($receipt->reference_type) {
                        EmptiesReceipt::REF_FROM_BOTTLER => $qty, // increases empties owed to bottler
                        EmptiesReceipt::REF_TO_BOTTLER => -$qty,  // reduces empties owed to bottler
                        default => -$qty,                         // customer/van returning empties reduces what they owe
                    };

                    $this->writeLineMovement($receipt, $line, EmptiesLedgerEntry::PARTY_WAREHOUSE, null, $warehouseDelta, $condition, $poster, $now);

                    if ($receipt->party_id !== null) {
                        $this->writeLineMovement($receipt, $line, $receipt->party_type, $receipt->party_id, $partyDelta, $condition, $poster, $now);
                    }
                }
            }

            $balanceAfter = $receipt->party_id !== null
                ? $this->snapshotPartyBalance($receipt->branch_id, $receipt->party_type, $receipt->party_id, $now)
                : null;

            $receipt->forceFill(['balance_after' => $balanceAfter])->save();
            $receipt->post($poster);

            return $receipt->refresh()->load('lines');
        });
    }

    private function writeLineMovement(
        EmptiesReceipt $receipt,
        EmptiesReceiptLine $line,
        string $partyType,
        ?int $partyId,
        int $delta,
        string $condition,
        User $user,
        CarbonImmutable $postedAt,
    ): void {
        if ($line->empty_case_product_id !== null) {
            $this->ledger->recordEmptyCaseSkuMovement(
                branchId: $receipt->branch_id,
                partyType: $partyType,
                partyId: $partyId,
                productId: $line->empty_case_product_id,
                casesDelta: $delta,
                condition: $condition,
                documentType: $receipt->getMorphClass(),
                documentId: $receipt->id,
                documentNo: $receipt->receipt_no,
                user: $user,
                postedAt: $postedAt,
            );
        } elseif ($line->returnable_item_id !== null) {
            $this->ledger->recordComponentMovement(
                branchId: $receipt->branch_id,
                partyType: $partyType,
                partyId: $partyId,
                returnableItemId: $line->returnable_item_id,
                qtyDelta: $delta,
                condition: $condition,
                documentType: $receipt->getMorphClass(),
                documentId: $receipt->id,
                documentNo: $receipt->receipt_no,
                user: $user,
                postedAt: $postedAt,
            );
        }
    }

    private function snapshotDepositPerUnit(?int $returnableItemId, ?int $emptyCaseProductId, CarbonImmutable $at): string
    {
        if ($returnableItemId !== null) {
            return $this->ledger->currentDeposit($returnableItemId, $at);
        }

        if ($emptyCaseProductId !== null) {
            $links = DB::table('returnable_links')
                ->where('empty_case_product_id', $emptyCaseProductId)
                ->selectRaw('returnable_item_id, MAX(qty_per_case) as qty_per_case')
                ->groupBy('returnable_item_id')
                ->get();

            $caseDeposit = BigDecimal::of('0.00');
            foreach ($links as $link) {
                $dep = BigDecimal::of($this->ledger->currentDeposit((int) $link->returnable_item_id, $at));
                $caseDeposit = $caseDeposit->plus($dep->multipliedBy((int) $link->qty_per_case));
            }

            return (string) Rounding::money($caseDeposit);
        }

        return '0.00';
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshotPartyBalance(int $branchId, string $partyType, int $partyId, CarbonImmutable $at): array
    {
        $bal = $this->ledger->partyBalance($branchId, $partyType, $partyId, $at);

        return [
            'cases' => $bal->cases,
            'total_value_etb' => $bal->totalValueEtb,
        ];
    }
}
