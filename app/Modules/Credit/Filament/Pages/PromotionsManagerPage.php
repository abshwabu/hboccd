<?php

namespace App\Modules\Credit\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Credit\Models\Promotion;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class PromotionsManagerPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-sparkles';

    protected static ?string $navigationGroup = 'Credit';

    protected static ?string $navigationLabel = 'Promotions';

    protected static ?string $title = 'Promotions Manager';

    protected static ?string $slug = 'credit-promotions';

    protected static string $view = 'filament.pages.credit-promotions';

    public string $name = '';

    public string $ruleType = Promotion::RULE_PERCENT_DISCOUNT;

    public string $paramValue = '5';

    public int $priority = 100;

    public static function canAccess(): bool
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return false;
        }

        $branchId = app(BranchContextContract::class)->currentBranchId();

        return app(AccessServiceContract::class)->can($user, 'credit.accounts.view', $branchId)
            || app(AccessServiceContract::class)->can($user, 'parties.customers.view', $branchId);
    }

    /**
     * @return list<Promotion>
     */
    public function getPromotionsProperty(): array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();
        $query = Promotion::query()->orderBy('priority')->orderByDesc('id');
        if ($branchId !== null) {
            $query->where(static function ($q) use ($branchId): void {
                $q->whereNull('branch_id')->orWhere('branch_id', $branchId);
            });
        }

        return $query->limit(50)->get()->all();
    }

    public function createPromotion(): void
    {
        if (trim($this->name) === '') {
            Notification::make()->title('Promotion name is required')->danger()->send();

            return;
        }

        $branchId = app(BranchContextContract::class)->currentBranchId();
        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        $params = match ($this->ruleType) {
            Promotion::RULE_FIXED_PRICE => ['fixed_price_pre_vat' => $this->paramValue],
            Promotion::RULE_FREE_CASES => ['buy_cases' => max(1, (int) $this->paramValue), 'free_cases' => 1],
            default => ['percent' => $this->paramValue],
        };

        Promotion::query()->create([
            'branch_id' => $branchId,
            'name' => trim($this->name),
            'starts_at' => $now,
            'ends_at' => $now->addDays(30),
            'rule_type' => $this->ruleType,
            'params' => $params,
            'priority' => $this->priority,
            'stackable' => false,
            'status' => Promotion::STATUS_ACTIVE,
        ]);

        $this->name = '';
        Notification::make()->title('Promotion created')->success()->send();
    }

    public function toggleStatus(int $promotionId): void
    {
        /** @var Promotion $promo */
        $promo = Promotion::query()->findOrFail($promotionId);
        $next = $promo->status === Promotion::STATUS_ACTIVE ? Promotion::STATUS_PAUSED : Promotion::STATUS_ACTIVE;
        $promo->forceFill(['status' => $next])->save();
        Notification::make()->title("Promotion {$promo->name} is now {$next}")->success()->send();
    }
}
