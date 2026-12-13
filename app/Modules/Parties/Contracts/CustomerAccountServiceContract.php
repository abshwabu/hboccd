<?php

namespace App\Modules\Parties\Contracts;

use App\Models\User;
use App\Modules\Parties\DTOs\CustomerTermsDTO;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\CustomerTermChange;
use Carbon\CarbonInterface;

interface CustomerAccountServiceContract
{
    public function activateAccount(
        Customer $customer,
        User $manager,
        string $creditLimit,
        int $termsDays,
        ?int $priceTierId = null,
        CarbonInterface|string|null $effectiveFrom = null,
        ?string $reason = null,
    ): CustomerTermChange;

    public function proposeTermChange(
        Customer $customer,
        User $proposer,
        string $creditLimit,
        int $termsDays,
        ?int $priceTierId = null,
        CarbonInterface|string|null $effectiveFrom = null,
        ?string $reason = null,
    ): CustomerTermChange;

    public function approveTermChange(CustomerTermChange $change, User $approver): CustomerTermChange;

    public function rejectTermChange(CustomerTermChange $change, User $approver, ?string $reason = null): CustomerTermChange;

    public function effectiveTerms(Customer $customer, CarbonInterface|string|null $date = null): CustomerTermsDTO;
}
