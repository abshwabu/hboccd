<?php

namespace App\Modules\Sales\Services;

use App\Modules\Sales\Contracts\CollectorGuard;
use App\Modules\Sales\Models\SalesOrder;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Default CollectorGuard: checks the customer's authorised_collectors list and requires an ID check tick.
 */
class DefaultCollectorGuard implements CollectorGuard
{
    public function assertAuthorised(
        SalesOrder $order,
        ?string $collectorName,
        ?string $collectorIdNumber,
        bool $idChecked,
    ): void {
        if (! $idChecked) {
            throw new DomainException('Collector ID check must be ticked before goods can be released.');
        }

        // Walk-in: must match the walk-in ID number captured at check-in/order entry
        if ($order->customer_id === null) {
            if ($order->walk_in_id_number !== null && $collectorIdNumber !== null
                && trim($order->walk_in_id_number) !== trim($collectorIdNumber)) {
                throw new DomainException('Walk-in collector ID number does not match the ID captured at check-in.');
            }

            return;
        }

        // Account customer: check authorised_collectors list
        $hasList = DB::table('authorised_collectors')
            ->where('customer_id', $order->customer_id)
            ->where('is_active', true)
            ->exists();

        if (! $hasList) {
            // No specific collectors restricted on file — ID check tick satisfies guard
            return;
        }

        $matched = DB::table('authorised_collectors')
            ->where('customer_id', $order->customer_id)
            ->where('is_active', true)
            ->where(static function ($q) use ($collectorName, $collectorIdNumber): void {
                if ($collectorIdNumber !== null && trim($collectorIdNumber) !== '') {
                    $q->where('id_number', trim($collectorIdNumber));
                } elseif ($collectorName !== null && trim($collectorName) !== '') {
                    $q->where('name', trim($collectorName));
                } else {
                    $q->whereRaw('1 = 0');
                }
            })
            ->exists();

        if (! $matched) {
            throw new DomainException('Collector is not on the customer\'s authorised collectors list.');
        }
    }
}
