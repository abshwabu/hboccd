<?php

namespace App\Modules\Sales\Filament\Resources\SalesOrderResource\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Sales\Contracts\DepotSalesServiceContract;
use App\Modules\Sales\Filament\Resources\SalesOrderResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\DB;

class ListSalesOrders extends ListRecords
{
    protected static string $resource = SalesOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newOrder')
                ->label('New Counter Order')
                ->icon('heroicon-o-plus-circle')
                ->form(function (): array {
                    $branchId = (int) (app(BranchContextContract::class)->currentBranchId() ?? 0);

                    return [
                        Select::make('customer_id')
                            ->label('Account Customer (leave blank for Walk-in)')
                            ->options(fn (): array => DB::table('customers')
                                ->where('branch_id', $branchId)
                                ->pluck('name', 'id')
                                ->map(static fn (mixed $v): string => (string) $v)
                                ->all())
                            ->searchable()
                            ->nullable(),
                        TextInput::make('walk_in_name')->label('Walk-in Name'),
                        TextInput::make('walk_in_id_number')->label('Walk-in ID Number (required for Walk-in)'),
                        Repeater::make('lines')
                            ->label('Order Lines (Barcode / SKU)')
                            ->schema([
                                Select::make('product_id')
                                    ->label('Product')
                                    ->options(fn (): array => DB::table('products')
                                        ->where('is_active', true)
                                        ->get(['id', 'code', 'name'])
                                        ->mapWithKeys(static fn (object $p): array => [(int) $p->id => "{$p->code} — {$p->name}"])
                                        ->all())
                                    ->searchable()
                                    ->required(),
                                TextInput::make('qty_cases')->label('Cases')->numeric()->minValue(1)->default(1)->required(),
                                TextInput::make('qty_loose')->label('Loose')->numeric()->minValue(0)->default(0),
                            ])
                            ->columns(3)
                            ->minItems(1)
                            ->required(),
                    ];
                })
                ->action(function (array $data): void {
                    $branchId = (int) (app(BranchContextContract::class)->currentBranchId() ?? 0);
                    $user = auth()->user();
                    if ($branchId <= 0 || ! $user instanceof User) {
                        return;
                    }

                    $order = app(DepotSalesServiceContract::class)->createOrder(
                        header: [
                            'branch_id' => $branchId,
                            'customer_id' => isset($data['customer_id']) && $data['customer_id'] !== '' ? (int) $data['customer_id'] : null,
                            'walk_in_name' => isset($data['walk_in_name']) ? (string) $data['walk_in_name'] : null,
                            'walk_in_id_number' => isset($data['walk_in_id_number']) ? (string) $data['walk_in_id_number'] : null,
                        ],
                        lines: array_values(array_map(static fn (array $l): array => [
                            'product_id' => (int) $l['product_id'],
                            'qty_cases' => (int) $l['qty_cases'],
                            'qty_loose' => (int) ($l['qty_loose'] ?? 0),
                        ], (array) $data['lines'])),
                        clerk: $user,
                    );

                    Notification::make()
                        ->title("Order {$order->order_no} reserved")
                        ->body("Total (incl. VAT): {$order->goods_incl_vat} ETB")
                        ->success()
                        ->send();
                }),
        ];
    }
}
