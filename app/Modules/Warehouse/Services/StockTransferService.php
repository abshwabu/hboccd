<?php

namespace App\Modules\Warehouse\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\DocumentNumberContract;
use App\Modules\Core\Contracts\SeparationOfDutiesContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Core\Contracts\SodActions;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\Contracts\StockTransferServiceContract;
use App\Modules\Warehouse\DTOs\StockDocumentRef;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Modules\Warehouse\Models\Location;
use App\Modules\Warehouse\Models\StockTransfer;
use App\Modules\Warehouse\Models\StockTransferLine;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StockTransferService implements StockTransferServiceContract
{
    public function __construct(
        private readonly StockServiceContract $stock,
        private readonly DocumentNumberContract $numbers,
        private readonly SettingsContract $settings,
        private readonly AccessServiceContract $access,
        private readonly SeparationOfDutiesContract $sod,
    ) {}

    /**
     * @param  list<array{product_id: int, batch_id: int, qty_units: int}>  $lines
     */
    public function createDraft(
        string $type,
        int $fromLocationId,
        int $toLocationId,
        array $lines,
        User $creator,
        ?string $notes = null,
    ): StockTransfer {
        if (! in_array($type, StockTransfer::TYPES, true)) {
            throw new InvalidArgumentException("Invalid transfer type [{$type}].");
        }

        if ($fromLocationId === $toLocationId) {
            throw new InvalidArgumentException('Source and destination locations must differ.');
        }

        if ($lines === []) {
            throw new InvalidArgumentException('At least one transfer line is required.');
        }

        /** @var Location|null $fromLoc */
        $fromLoc = Location::withoutGlobalScopes()->find($fromLocationId);
        /** @var Location|null $toLoc */
        $toLoc = Location::withoutGlobalScopes()->find($toLocationId);

        if ($fromLoc === null || $toLoc === null) {
            throw new DomainException('Source or destination location not found.');
        }

        $isInterbranch = $type === StockTransfer::TYPE_BRANCH || $fromLoc->branch_id !== $toLoc->branch_id;
        if ($isInterbranch) {
            $this->assertInterbranchEnabled($fromLoc->branch_id);
            $type = StockTransfer::TYPE_BRANCH;
        }

        if (! $this->access->can($creator, 'warehouse.transfers.create', $fromLoc->branch_id)) {
            throw new AuthorizationException('You do not have permission to create stock transfers.');
        }

        return DB::transaction(function () use ($type, $fromLoc, $toLoc, $lines, $creator, $notes): StockTransfer {
            $transferNo = $this->numbers->next('stock_transfer', $fromLoc->branch_id);

            /** @var StockTransfer $transfer */
            $transfer = StockTransfer::withoutGlobalScopes()->create([
                'branch_id' => $fromLoc->branch_id,
                'transfer_no' => $transferNo,
                'type' => $type,
                'from_branch_id' => $fromLoc->branch_id,
                'to_branch_id' => $toLoc->branch_id,
                'from_location_id' => $fromLoc->id,
                'to_location_id' => $toLoc->id,
                'status' => StockTransfer::STATUS_DRAFT,
                'created_by' => $creator->id,
                'notes' => $notes,
            ]);

            foreach ($lines as $line) {
                if ($line['qty_units'] <= 0) {
                    throw new InvalidArgumentException('Transfer line qty_units must be positive.');
                }

                StockTransferLine::query()->create([
                    'stock_transfer_id' => $transfer->id,
                    'product_id' => $line['product_id'],
                    'batch_id' => $line['batch_id'],
                    'qty_units' => $line['qty_units'],
                ]);
            }

            return $transfer->load('lines');
        });
    }

    public function dispatch(StockTransfer $transfer, User $user): StockTransfer
    {
        if ($transfer->status !== StockTransfer::STATUS_DRAFT) {
            throw new DomainException("Only draft transfers can be dispatched (current status: {$transfer->status}).");
        }

        if ($transfer->isInterbranch()) {
            $this->assertInterbranchEnabled($transfer->from_branch_id);
        }

        if (! $this->access->can($user, 'warehouse.transfers.post', $transfer->from_branch_id)) {
            throw new AuthorizationException('You do not have permission to dispatch stock transfers.');
        }

        $this->sod->assertAndRecord($user, SodActions::STOCK_MOVEMENT_POST, "stock_transfer:{$transfer->id}", $transfer);

        $transfer->loadMissing('lines');
        if ($transfer->lines->isEmpty()) {
            throw new DomainException('Cannot dispatch a stock transfer with no lines.');
        }

        return DB::transaction(function () use ($transfer, $user): StockTransfer {
            $doc = StockDocumentRef::fromModel($transfer, $transfer->transfer_no, $user, "Transfer {$transfer->transfer_no} dispatched");

            foreach ($transfer->lines as $line) {
                $moved = $this->stock->changeStatus(
                    productId: $line->product_id,
                    batchId: $line->batch_id,
                    locationId: $transfer->from_location_id,
                    fromStatus: StockStatus::AVAILABLE,
                    toStatus: StockStatus::IN_TRANSIT,
                    qty: $line->qty_units,
                    document: $doc,
                );

                $line->forceFill([
                    'dispatch_ledger_ids' => [$moved['out']->id, $moved['in']->id],
                ])->save();
            }

            $transfer->forceFill([
                'status' => StockTransfer::STATUS_IN_TRANSIT,
                'dispatched_by' => $user->id,
                'dispatched_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
            ])->save();

            return $transfer->refresh()->load('lines');
        });
    }

    public function receive(StockTransfer $transfer, User $receiver): StockTransfer
    {
        if ($transfer->status !== StockTransfer::STATUS_IN_TRANSIT) {
            throw new DomainException("Only in-transit transfers can be received (current status: {$transfer->status}).");
        }

        if (! $this->access->can($receiver, 'warehouse.transfers.post', $transfer->to_branch_id)) {
            throw new AuthorizationException('Receiver does not have permission to receive stock transfers at the destination branch.');
        }

        if ($transfer->isInterbranch()) {
            $this->assertInterbranchEnabled($transfer->from_branch_id);

            if ($receiver->id === $transfer->created_by || $receiver->id === $transfer->dispatched_by) {
                throw new AuthorizationException('Inter-branch transfers must be received by a second user at the receiving branch.');
            }
        }

        $this->sod->assertAndRecord($receiver, SodActions::STOCK_MOVEMENT_POST, "stock_transfer_rcv:{$transfer->id}", $transfer);

        $transfer->loadMissing('lines');

        return DB::transaction(function () use ($transfer, $receiver): StockTransfer {
            $doc = StockDocumentRef::fromModel($transfer, $transfer->transfer_no, $receiver, "Transfer {$transfer->transfer_no} received");

            foreach ($transfer->lines as $line) {
                if ($transfer->isInterbranch()) {
                    $moved = $this->stock->completeInterbranchTransit(
                        productId: $line->product_id,
                        batchId: $line->batch_id,
                        fromLocationId: $transfer->from_location_id,
                        toLocationId: $transfer->to_location_id,
                        qty: $line->qty_units,
                        document: $doc,
                    );
                    $receiveIds = [$moved['out']->id, $moved['in']->id];
                } else {
                    $movedLoc = $this->stock->transfer(
                        productId: $line->product_id,
                        batchId: $line->batch_id,
                        fromLocationId: $transfer->from_location_id,
                        toLocationId: $transfer->to_location_id,
                        qty: $line->qty_units,
                        document: $doc,
                        status: StockStatus::IN_TRANSIT,
                    );
                    $madeAvailable = $this->stock->changeStatus(
                        productId: $line->product_id,
                        batchId: $line->batch_id,
                        locationId: $transfer->to_location_id,
                        fromStatus: StockStatus::IN_TRANSIT,
                        toStatus: StockStatus::AVAILABLE,
                        qty: $line->qty_units,
                        document: $doc,
                    );
                    $receiveIds = [$movedLoc['out']->id, $movedLoc['in']->id, $madeAvailable['out']->id, $madeAvailable['in']->id];
                }

                $line->forceFill(['receive_ledger_ids' => $receiveIds])->save();
            }

            $transfer->forceFill([
                'status' => StockTransfer::STATUS_RECEIVED,
                'received_by' => $receiver->id,
                'received_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
            ])->save();

            return $transfer->refresh()->load('lines');
        });
    }

    public function cancel(StockTransfer $transfer, User $user, string $reason): StockTransfer
    {
        if (! in_array($transfer->status, [StockTransfer::STATUS_DRAFT, StockTransfer::STATUS_IN_TRANSIT], true)) {
            throw new DomainException("Cannot cancel a transfer in status [{$transfer->status}].");
        }

        if (! $this->access->can($user, 'warehouse.transfers.reverse', $transfer->from_branch_id)
            && ! $this->access->can($user, 'warehouse.transfers.edit', $transfer->from_branch_id)) {
            throw new AuthorizationException('You do not have permission to cancel this stock transfer.');
        }

        return DB::transaction(function () use ($transfer, $user, $reason): StockTransfer {
            if ($transfer->status === StockTransfer::STATUS_IN_TRANSIT) {
                $transfer->loadMissing('lines');
                $ledgerIds = [];
                foreach ($transfer->lines as $line) {
                    foreach ($line->dispatch_ledger_ids ?? [] as $id) {
                        $ledgerIds[] = (int) $id;
                    }
                }

                if ($ledgerIds !== []) {
                    $this->stock->reverse($ledgerIds, "Transfer cancelled: {$reason}", $user);
                }
            }

            $transfer->forceFill([
                'status' => StockTransfer::STATUS_CANCELLED,
                'notes' => trim(($transfer->notes ? $transfer->notes.' | ' : '').'Cancelled: '.$reason),
            ])->save();

            return $transfer->refresh();
        });
    }

    private function assertInterbranchEnabled(int $branchId): void
    {
        $enabled = false;
        try {
            $enabled = (bool) $this->settings->get('interbranch_transfers_enabled', $branchId);
        } catch (InvalidArgumentException) {
            $enabled = false;
        }

        if (! $enabled) {
            throw new DomainException('Inter-branch transfers are disabled by settings (interbranch_transfers_enabled = false).');
        }
    }
}
