<?php

namespace App\Modules\Parties\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\SeparationOfDutiesContract;
use App\Modules\Core\Contracts\SodActions;
use App\Modules\Parties\Contracts\CustomerAccountServiceContract;
use App\Modules\Parties\DTOs\CustomerTermsDTO;
use App\Modules\Parties\Models\AuthorisedCollector;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\CustomerTermChange;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CustomerAccountService implements CustomerAccountServiceContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly SeparationOfDutiesContract $sod,
    ) {}

    public function activateAccount(
        Customer $customer,
        User $manager,
        string $creditLimit,
        int $termsDays,
        ?int $priceTierId = null,
        CarbonInterface|string|null $effectiveFrom = null,
        ?string $reason = null,
    ): CustomerTermChange {
        if (! $this->access->can($manager, 'parties.customers.approve', $customer->branch_id)) {
            throw new AuthorizationException('You do not have permission to activate customer accounts.');
        }

        if (! $customer->isPending()) {
            throw new DomainException("Only pending customers can be activated (current status: {$customer->status}).");
        }

        if ($customer->created_by !== null && $customer->created_by === $manager->id) {
            throw new AuthorizationException('SoD violation: the user who proposed or opened this customer account cannot activate it.');
        }

        $roundedLimit = $this->validateTerms($creditLimit, $termsDays, $priceTierId);
        $asOf = $this->normalizeDate($effectiveFrom);

        return DB::transaction(function () use ($customer, $manager, $roundedLimit, $termsDays, $priceTierId, $asOf, $reason): CustomerTermChange {
            $customer->forceFill([
                'status' => Customer::STATUS_ACTIVE,
                'credit_limit' => (string) $roundedLimit,
                'terms_days' => $termsDays,
                'price_tier_id' => $priceTierId,
            ])->save();

            /** @var CustomerTermChange $change */
            $change = CustomerTermChange::query()->create([
                'branch_id' => $customer->branch_id,
                'customer_id' => $customer->id,
                'credit_limit' => (string) $roundedLimit,
                'terms_days' => $termsDays,
                'price_tier_id' => $priceTierId,
                'effective_from' => $asOf->toDateString(),
                'effective_to' => null,
                'status' => CustomerTermChange::STATUS_APPROVED,
                'proposed_by' => $manager->id,
                'approved_by' => $manager->id,
                'approved_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
                'reason' => $reason ?? 'Initial account activation',
            ]);

            return $change;
        });
    }

    public function proposeTermChange(
        Customer $customer,
        User $proposer,
        string $creditLimit,
        int $termsDays,
        ?int $priceTierId = null,
        CarbonInterface|string|null $effectiveFrom = null,
        ?string $reason = null,
    ): CustomerTermChange {
        if (! $this->access->can($proposer, 'parties.customers.edit', $customer->branch_id)
            && ! $this->access->can($proposer, 'credit.limits.create', $customer->branch_id)) {
            throw new AuthorizationException('You do not have permission to propose customer credit or tier changes.');
        }

        $roundedLimit = $this->validateTerms($creditLimit, $termsDays, $priceTierId);
        $asOf = $this->normalizeDate($effectiveFrom);

        return DB::transaction(function () use ($customer, $proposer, $roundedLimit, $termsDays, $priceTierId, $asOf, $reason): CustomerTermChange {
            /** @var CustomerTermChange $change */
            $change = CustomerTermChange::query()->create([
                'branch_id' => $customer->branch_id,
                'customer_id' => $customer->id,
                'credit_limit' => (string) $roundedLimit,
                'terms_days' => $termsDays,
                'price_tier_id' => $priceTierId,
                'effective_from' => $asOf->toDateString(),
                'effective_to' => null,
                'status' => CustomerTermChange::STATUS_PENDING,
                'proposed_by' => $proposer->id,
                'reason' => $reason,
            ]);

            $chainKey = $this->chainKey($change);
            $this->sod->assertAndRecord($proposer, SodActions::CREDIT_LIMIT_PROPOSE, $chainKey, $change);
            $this->sod->assertAndRecord($proposer, SodActions::PRICE_CHANGE_PROPOSE, $chainKey, $change);

            return $change;
        });
    }

    public function approveTermChange(CustomerTermChange $change, User $approver): CustomerTermChange
    {
        if (! $this->access->can($approver, 'parties.customers.approve', $change->branch_id)
            && ! $this->access->can($approver, 'credit.limits.approve', $change->branch_id)) {
            throw new AuthorizationException('You do not have permission to approve customer credit or tier changes.');
        }

        if (! $change->isPending()) {
            throw new DomainException("Only pending term changes can be approved (current status: {$change->status}).");
        }

        if ($change->proposed_by === $approver->id) {
            throw new AuthorizationException('SoD Rule 10 violation: the proposer of a credit-limit or tier change cannot approve it.');
        }

        $chainKey = $this->chainKey($change);
        $this->sod->assertAndRecord($approver, SodActions::CREDIT_LIMIT_APPROVE, $chainKey, $change);
        $this->sod->assertAndRecord($approver, SodActions::PRICE_CHANGE_APPROVE, $chainKey, $change);

        return DB::transaction(function () use ($change, $approver): CustomerTermChange {
            $effectiveFrom = $change->effective_from;
            $previousDay = $effectiveFrom->subDay()->toDateString();

            // Close prior open/overlapping approved term changes for this customer
            CustomerTermChange::query()
                ->where('customer_id', $change->customer_id)
                ->where('id', '!=', $change->id)
                ->where('status', CustomerTermChange::STATUS_APPROVED)
                ->whereDate('effective_from', '<', $effectiveFrom->toDateString())
                ->where(static function (Builder $query) use ($effectiveFrom): void {
                    $query->whereNull('effective_to')
                        ->orWhereDate('effective_to', '>=', $effectiveFrom->toDateString());
                })
                ->update(['effective_to' => $previousDay]);

            $change->forceFill([
                'status' => CustomerTermChange::STATUS_APPROVED,
                'approved_by' => $approver->id,
                'approved_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
            ])->save();

            $today = CarbonImmutable::now('Africa/Addis_Ababa')->startOfDay();
            if ($effectiveFrom->lessThanOrEqualTo($today)) {
                $change->customer->forceFill([
                    'credit_limit' => $change->credit_limit,
                    'terms_days' => $change->terms_days,
                    'price_tier_id' => $change->price_tier_id,
                ])->save();
            }

            return $change->refresh();
        });
    }

    public function rejectTermChange(CustomerTermChange $change, User $approver, ?string $reason = null): CustomerTermChange
    {
        if (! $this->access->can($approver, 'parties.customers.approve', $change->branch_id)
            && ! $this->access->can($approver, 'credit.limits.approve', $change->branch_id)) {
            throw new AuthorizationException('You do not have permission to reject customer credit or tier changes.');
        }

        if (! $change->isPending()) {
            throw new DomainException("Only pending term changes can be rejected (current status: {$change->status}).");
        }

        $change->forceFill([
            'status' => CustomerTermChange::STATUS_REJECTED,
            'approved_by' => $approver->id,
            'approved_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
            'reason' => $reason !== null ? trim(($change->reason ? $change->reason.' | ' : '').'Rejected: '.$reason) : $change->reason,
        ])->save();

        return $change->refresh();
    }

    public function effectiveTerms(Customer $customer, CarbonInterface|string|null $date = null): CustomerTermsDTO
    {
        $asOf = $this->normalizeDate($date);
        $asOfString = $asOf->toDateString();

        /** @var CustomerTermChange|null $effective */
        $effective = CustomerTermChange::query()
            ->where('customer_id', $customer->id)
            ->where('status', CustomerTermChange::STATUS_APPROVED)
            ->whereDate('effective_from', '<=', $asOfString)
            ->where(static function (Builder $query) use ($asOfString): void {
                $query->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $asOfString);
            })
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();

        $creditLimit = $effective !== null
            ? Rounding::money($effective->credit_limit)
            : Rounding::money($customer->credit_limit);

        $termsDays = $effective !== null ? $effective->terms_days : $customer->terms_days;
        $priceTierId = $effective !== null ? $effective->price_tier_id : $customer->price_tier_id;

        $tierCode = null;
        if ($priceTierId !== null) {
            $rawCode = DB::table('price_lists')->where('id', $priceTierId)->value('tier_code');
            $tierCode = is_string($rawCode) && $rawCode !== '' ? $rawCode : null;
        }

        return new CustomerTermsDTO(
            customerId: $customer->id,
            asOfDate: $asOfString,
            creditLimit: $creditLimit,
            termsDays: $termsDays,
            priceTierId: $priceTierId,
            tierCode: $tierCode,
        );
    }

    public function canBeInvoiced(Customer $customer): bool
    {
        return $customer->isActive();
    }

    public function assertCanBeInvoiced(Customer $customer): void
    {
        if (! $this->canBeInvoiced($customer)) {
            throw new DomainException("Customer [{$customer->code}] cannot be invoiced while status is [{$customer->status}].");
        }
    }

    /**
     * @return Collection<int, AuthorisedCollector>
     */
    public function activeCollectors(Customer $customer): Collection
    {
        return $customer->activeCollectors()->orderBy('name')->get();
    }

    private function validateTerms(string $creditLimit, int $termsDays, ?int $priceTierId): BigDecimal
    {
        $rounded = Rounding::money($creditLimit);
        if ($rounded->isNegative()) {
            throw new InvalidArgumentException('Credit limit cannot be negative.');
        }

        if ($termsDays < 0) {
            throw new InvalidArgumentException('Credit terms days cannot be negative.');
        }

        if ($priceTierId !== null) {
            $isTierList = DB::table('price_lists')
                ->where('id', $priceTierId)
                ->where('channel', 'tier')
                ->exists();

            if (! $isTierList) {
                throw new InvalidArgumentException('Selected price tier must reference a tier price list.');
            }
        }

        return $rounded;
    }

    private function chainKey(CustomerTermChange $change): string
    {
        return "customer-term-change:{$change->id}";
    }

    private function normalizeDate(CarbonInterface|string|null $date): CarbonImmutable
    {
        if ($date === null) {
            return CarbonImmutable::now('Africa/Addis_Ababa')->startOfDay();
        }

        if ($date instanceof CarbonInterface) {
            return CarbonImmutable::instance($date)->startOfDay();
        }

        return CarbonImmutable::parse($date, 'Africa/Addis_Ababa')->startOfDay();
    }
}
