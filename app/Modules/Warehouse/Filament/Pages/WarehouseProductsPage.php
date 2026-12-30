<?php

namespace App\Modules\Warehouse\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\DTOs\StockDocumentRef;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Modules\Warehouse\Models\Batch;
use App\Support\BranchOptions;
use Carbon\CarbonImmutable;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Throwable;

class WarehouseProductsPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-cube';

    protected static ?string $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Products';

    protected static ?string $title = 'Warehouse Products & Stock Adjustments';

    protected static ?string $slug = 'warehouse-products';

    protected static ?int $navigationSort = 1;

    protected static string $view = 'filament.pages.warehouse-products';

    public string $search = '';

    public string $stockFilter = 'all';

    public static function canAccess(): bool
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return false;
        }

        $branchId = app(BranchContextContract::class)->currentBranchId();
        $access = app(AccessServiceContract::class);

        return $access->can($user, 'warehouse.stock.view', $branchId)
            || $access->can($user, 'warehouse.transfers.view', $branchId);
    }

    public function addStockAction(): Action
    {
        return Action::make('addStock')
            ->label('Add Stock (+)')
            ->icon('heroicon-o-plus-circle')
            ->color('success')
            ->modalHeading('Add Product Stock to Warehouse')
            ->modalSubmitActionLabel('Add Stock')
            ->fillForm(static function (array $arguments): array {
                $locs = BranchOptions::locations();

                return [
                    'product_id' => isset($arguments['product_id']) ? (int) $arguments['product_id'] : null,
                    'location_id' => $locs !== [] ? (int) array_key_first($locs) : null,
                    'qty_cases' => 1,
                    'batch_code' => 'WH-IN-'.CarbonImmutable::now('Africa/Addis_Ababa')->format('Ymd'),
                    'expiry_date' => CarbonImmutable::now('Africa/Addis_Ababa')->addMonths(6)->toDateString(),
                    'reason' => 'Direct warehouse stock addition',
                ];
            })
            ->form([
                Select::make('product_id')
                    ->label('Product')
                    ->options(fn (): array => $this->productOptions())
                    ->searchable()
                    ->required(),
                Select::make('location_id')
                    ->label('Warehouse Location')
                    ->options(static fn (): array => BranchOptions::locations())
                    ->searchable()
                    ->required(),
                TextInput::make('qty_cases')
                    ->label('Quantity to Add (Cases)')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->default(1)
                    ->required(),
                TextInput::make('batch_code')
                    ->label('Batch / Load Code')
                    ->default(fn (): string => 'WH-IN-'.CarbonImmutable::now('Africa/Addis_Ababa')->format('Ymd'))
                    ->maxLength(80)
                    ->required(),
                DatePicker::make('expiry_date')
                    ->label('Expiry Date')
                    ->default(fn (): string => CarbonImmutable::now('Africa/Addis_Ababa')->addMonths(6)->toDateString())
                    ->required(),
                TextInput::make('reason')
                    ->label('Reason / Reference')
                    ->default('Direct warehouse stock addition')
                    ->maxLength(255)
                    ->required(),
            ])
            ->action(function (array $data): void {
                $user = auth()->user();
                $branchId = (int) (app(BranchContextContract::class)->currentBranchId() ?? 0);
                if (! $user instanceof User || $branchId <= 0) {
                    Notification::make()->title('Select a specific branch first')->danger()->send();

                    return;
                }

                try {
                    $productId = (int) $data['product_id'];
                    $locationId = (int) $data['location_id'];
                    $qtyCases = max(1, (int) $data['qty_cases']);
                    $product = DB::table('products')->where('id', $productId)->first(['id', 'code', 'name', 'units_per_case']);
                    if ($product === null) {
                        throw new DomainException('Selected product was not found.');
                    }

                    $unitsPerCase = max(1, (int) $product->units_per_case);
                    $qtyUnits = $qtyCases * $unitsPerCase;
                    $now = CarbonImmutable::now('Africa/Addis_Ababa');

                    /** @var Batch $batch */
                    $batch = Batch::query()->firstOrCreate(
                        [
                            'product_id' => $productId,
                            'batch_code' => trim((string) $data['batch_code']),
                        ],
                        [
                            'production_date' => $now->toDateString(),
                            'expiry_date' => (string) $data['expiry_date'],
                        ],
                    );

                    $docNo = 'WH-ADD-'.$now->format('YmdHis');
                    app(StockServiceContract::class)->receive(
                        productId: $productId,
                        batchId: $batch->id,
                        locationId: $locationId,
                        qty: $qtyUnits,
                        status: StockStatus::AVAILABLE,
                        document: new StockDocumentRef(
                            documentType: 'warehouse_stock_add',
                            documentId: $batch->id,
                            documentNo: $docNo,
                            userId: $user->id,
                            reason: trim((string) $data['reason']),
                            postedAt: $now,
                        ),
                    );

                    Notification::make()
                        ->title("Added {$qtyCases} case(s) of {$product->name}")
                        ->body("{$qtyUnits} units received into batch {$batch->batch_code} ({$docNo}).")
                        ->success()
                        ->send();
                } catch (Throwable $e) {
                    Notification::make()->title('Failed to add stock')->body($e->getMessage())->danger()->send();
                }
            });
    }

    public function deductStockAction(): Action
    {
        return Action::make('deductStock')
            ->label('Deduct Stock (-)')
            ->icon('heroicon-o-minus-circle')
            ->color('danger')
            ->modalHeading('Deduct Product Stock from Warehouse (FEFO)')
            ->modalSubmitActionLabel('Deduct Stock')
            ->fillForm(static fn (array $arguments): array => [
                'product_id' => isset($arguments['product_id']) ? (int) $arguments['product_id'] : null,
                'qty_cases' => 1,
            ])
            ->form([
                Select::make('product_id')
                    ->label('Product')
                    ->options(fn (): array => $this->productOptions())
                    ->searchable()
                    ->required(),
                TextInput::make('qty_cases')
                    ->label('Quantity to Deduct (Cases)')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->default(1)
                    ->required(),
                TextInput::make('reason')
                    ->label('Reason (Required)')
                    ->placeholder('e.g., Breakage, damaged cases, internal issue, count correction')
                    ->maxLength(255)
                    ->required(),
            ])
            ->action(function (array $data): void {
                $user = auth()->user();
                $branchId = (int) (app(BranchContextContract::class)->currentBranchId() ?? 0);
                if (! $user instanceof User || $branchId <= 0) {
                    Notification::make()->title('Select a specific branch first')->danger()->send();

                    return;
                }

                try {
                    $productId = (int) $data['product_id'];
                    $qtyCases = max(1, (int) $data['qty_cases']);
                    $product = DB::table('products')->where('id', $productId)->first(['id', 'code', 'name', 'units_per_case']);
                    if ($product === null) {
                        throw new DomainException('Selected product was not found.');
                    }

                    $unitsPerCase = max(1, (int) $product->units_per_case);
                    $unitsNeeded = $qtyCases * $unitsPerCase;
                    $now = CarbonImmutable::now('Africa/Addis_Ababa');
                    $docNo = 'WH-DED-'.$now->format('YmdHis');
                    $reason = trim((string) $data['reason']);

                    DB::transaction(function () use ($branchId, $productId, $unitsNeeded, $docNo, $user, $reason, $now): void {
                        $balances = DB::table('stock_balances')
                            ->join('batches', 'batches.id', '=', 'stock_balances.batch_id')
                            ->where('stock_balances.branch_id', $branchId)
                            ->where('stock_balances.product_id', $productId)
                            ->where('stock_balances.status', StockStatus::AVAILABLE)
                            ->where('stock_balances.quantity_units', '>', 0)
                            ->orderBy('batches.expiry_date')
                            ->orderBy('stock_balances.id')
                            ->get([
                                'stock_balances.id',
                                'stock_balances.batch_id',
                                'stock_balances.location_id',
                                'stock_balances.quantity_units',
                            ]);

                        $totalAvailable = (int) $balances->sum('quantity_units');
                        if ($totalAvailable < $unitsNeeded) {
                            throw new DomainException("Insufficient stock in this branch (available: {$totalAvailable} units, requested: {$unitsNeeded} units).");
                        }

                        $remaining = $unitsNeeded;
                        $stockService = app(StockServiceContract::class);

                        foreach ($balances as $bal) {
                            if ($remaining <= 0) {
                                break;
                            }

                            $take = min($remaining, (int) $bal->quantity_units);
                            $stockService->issue(
                                productId: $productId,
                                batchId: (int) $bal->batch_id,
                                locationId: (int) $bal->location_id,
                                qty: $take,
                                document: new StockDocumentRef(
                                    documentType: 'warehouse_stock_deduct',
                                    documentId: (int) $bal->id,
                                    documentNo: $docNo,
                                    userId: $user->id,
                                    reason: $reason,
                                    postedAt: $now,
                                ),
                                fromStatus: StockStatus::AVAILABLE,
                            );

                            $remaining -= $take;
                        }
                    });

                    Notification::make()
                        ->title("Deducted {$qtyCases} case(s) of {$product->name}")
                        ->body("{$unitsNeeded} units issued via FEFO ({$docNo}).")
                        ->success()
                        ->send();
                } catch (Throwable $e) {
                    Notification::make()->title('Failed to deduct stock')->body($e->getMessage())->danger()->send();
                }
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->addStockAction(),
            $this->deductStockAction(),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function productOptions(): array
    {
        return DB::table('products')
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'code', 'name'])
            ->mapWithKeys(static fn (object $p): array => [(int) $p->id => "{$p->name} ({$p->code})"])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function getProductsDataProperty(): array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();

        $query = DB::table('products')
            ->where('status', 'active')
            ->when(trim($this->search) !== '', function ($q): void {
                $like = '%'.trim($this->search).'%';
                $q->where(static function ($sub) use ($like): void {
                    $sub->where('name', 'like', $like)
                        ->orWhere('code', 'like', $like)
                        ->orWhere('brand', 'like', $like);
                });
            })
            ->orderBy('name');

        $products = $query->get(['id', 'code', 'name', 'brand', 'pack_size', 'units_per_case', 'is_returnable']);

        $stockByProduct = DB::table('stock_balances')
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->where('status', StockStatus::AVAILABLE)
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(quantity_units) as available_units')
            ->pluck('available_units', 'product_id')
            ->all();

        $rows = [];
        $totalCases = 0;
        $inStockCount = 0;
        $outOfStockCount = 0;

        foreach ($products as $p) {
            $units = (int) ($stockByProduct[$p->id] ?? 0);
            $upc = max(1, (int) $p->units_per_case);
            $cases = intdiv($units, $upc);

            if ($units > 0) {
                $inStockCount++;
            } else {
                $outOfStockCount++;
            }
            $totalCases += $cases;

            if ($this->stockFilter === 'in_stock' && $units <= 0) {
                continue;
            }
            if ($this->stockFilter === 'out_of_stock' && $units > 0) {
                continue;
            }

            $rows[] = [
                'id' => (int) $p->id,
                'code' => (string) $p->code,
                'name' => (string) $p->name,
                'brand' => (string) $p->brand,
                'pack_size' => (string) $p->pack_size,
                'units_per_case' => $upc,
                'is_returnable' => (bool) $p->is_returnable,
                'available_units' => $units,
                'available_cases' => $cases,
            ];
        }

        return [
            'rows' => $rows,
            'total_products' => $products->count(),
            'in_stock_count' => $inStockCount,
            'out_of_stock_count' => $outOfStockCount,
            'total_cases' => $totalCases,
        ];
    }
}
