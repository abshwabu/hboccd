<?php

namespace App\Modules\Sales\Filament\Pages;

use App\Models\User;
use App\Modules\Catalog\Contracts\DepositResolverContract;
use App\Modules\Catalog\Contracts\PriceResolverContract;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Contracts\DepotSalesServiceContract;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\SalesInvoice;
use App\Support\CodeGenerator;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/**
 * 3-step Cashier Counter (POS): 1. Select Products -> 2. Select Customer -> 3. Payment.
 */
class CashierPosPage extends Page
{
    use WithFileUploads;

    protected static ?string $navigationIcon = 'heroicon-o-calculator';

    protected static ?string $navigationGroup = 'Sales';

    protected static ?string $navigationLabel = 'Cashier Counter (POS)';

    protected static ?string $slug = 'cashier-pos';

    protected static ?int $navigationSort = 5;

    protected static string $view = 'sales::cashier-pos';

    /** Current POS step: 1 = Products, 2 = Customer, 3 = Payment */
    public int $step = 1;

    public string $barcodeQuery = '';

    public string $stockFilter = 'all';

    /** @var array<int, int> Map of product_id => qty_cases */
    public array $cart = [];

    public string $customerType = 'registered';

    public string $customerSearch = '';

    public ?int $selectedCustomerId = null;

    public string $walkInName = '';

    public string $walkInIdNumber = '';

    public string $paymentMethod = Payment::METHOD_CASH;

    public string $amountPaid = '';

    public string $emptiesCreditEtb = '0.00';

    public string $fsNumber = '';

    public ?int $bankAccountId = null;

    public string $transactionRef = '';

    public mixed $bankReceiptPhoto = null;

    public string $orderNotes = '';

    /** @var array<string, mixed>|null */
    public ?array $completedSale = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && (app(AccessServiceContract::class)->can($user, 'finance.receipts.create')
                || app(AccessServiceContract::class)->can($user, 'sales.invoices.view'));
    }

    public function addToCart(int $productId): void
    {
        $availableCases = $this->availableCasesForProduct($productId);
        if ($availableCases <= 0) {
            Notification::make()
                ->title('Product is out of stock')
                ->body('No available cases in this branch.')
                ->warning()
                ->send();

            return;
        }

        $this->completedSale = null;
        $current = (int) ($this->cart[$productId] ?? 0);
        if ($current >= $availableCases) {
            $this->cart[$productId] = $availableCases;
            Notification::make()
                ->title("Only {$availableCases} case(s) available in stock")
                ->warning()
                ->send();

            return;
        }

        $this->cart[$productId] = $current + 1;
    }

    public function decrementCart(int $productId): void
    {
        $current = (int) ($this->cart[$productId] ?? 0);
        if ($current <= 1) {
            unset($this->cart[$productId]);

            return;
        }

        $this->cart[$productId] = $current - 1;
    }

    public function setCartQty(int $productId, mixed $qty): void
    {
        $parsed = (int) $qty;
        if ($parsed <= 0) {
            unset($this->cart[$productId]);

            return;
        }

        $availableCases = $this->availableCasesForProduct($productId);
        if ($availableCases <= 0) {
            unset($this->cart[$productId]);
            Notification::make()
                ->title('Product is out of stock')
                ->warning()
                ->send();

            return;
        }

        if ($parsed > $availableCases) {
            $parsed = $availableCases;
            Notification::make()
                ->title("Quantity capped at {$availableCases} available case(s)")
                ->warning()
                ->send();
        }

        $this->cart[$productId] = $parsed;
    }

    public function removeFromCart(int $productId): void
    {
        unset($this->cart[$productId]);
    }

    public function clearCart(): void
    {
        $this->cart = [];
        $this->step = 1;
    }

    public function selectCustomer(int $customerId): void
    {
        $this->customerType = 'registered';
        $this->selectedCustomerId = $customerId;
    }

    public function goToStep(int $targetStep): void
    {
        if ($targetStep <= 1) {
            $this->step = 1;

            return;
        }

        if ($this->cart === []) {
            Notification::make()
                ->title('Select at least one product first')
                ->body('Add Coca-Cola products to the cart before continuing to customer selection.')
                ->warning()
                ->send();

            return;
        }

        if ($targetStep === 2) {
            $this->step = 2;

            return;
        }

        if ($targetStep >= 3) {
            if ($this->customerType === 'registered' && $this->selectedCustomerId === null) {
                Notification::make()
                    ->title('Select a customer to continue')
                    ->body('Choose a registered customer from the list, or switch to Walk-in Customer.')
                    ->warning()
                    ->send();

                return;
            }

            if ($this->customerType === 'walk_in' && trim($this->walkInIdNumber) === '') {
                Notification::make()
                    ->title('Walk-in ID number is required')
                    ->body('Enter the walk-in customer’s ID number before proceeding to payment.')
                    ->warning()
                    ->send();

                return;
            }

            $totals = $this->calculateCartTotals();
            $this->amountPaid = $totals['net_due'];
            $this->step = 3;
        }
    }

    public function updatedEmptiesCreditEtb(): void
    {
        if ($this->step === 3) {
            $totals = $this->calculateCartTotals();
            $this->amountPaid = $totals['net_due'];
        }
    }

    public function completeSale(): void
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return;
        }

        $branchId = (int) (app(BranchContextContract::class)->currentBranchId() ?? 0);
        if ($branchId <= 0) {
            Notification::make()
                ->title('Select a specific branch first')
                ->body('Switch from Consolidated mode to an active branch in the top-right dropdown before creating a sale.')
                ->danger()
                ->send();

            return;
        }

        if ($this->cart === []) {
            Notification::make()->title('Cart is empty')->warning()->send();
            $this->step = 1;

            return;
        }

        $lines = [];
        foreach ($this->cart as $productId => $qtyCases) {
            if ((int) $qtyCases > 0) {
                $lines[] = [
                    'product_id' => (int) $productId,
                    'qty_cases' => (int) $qtyCases,
                ];
            }
        }

        $header = [
            'branch_id' => $branchId,
            'customer_id' => $this->customerType === 'registered' ? $this->selectedCustomerId : null,
            'walk_in_name' => $this->customerType === 'walk_in' && trim($this->walkInName) !== '' ? trim($this->walkInName) : null,
            'walk_in_id_number' => $this->customerType === 'walk_in' ? trim($this->walkInIdNumber) : null,
            'channel' => SalesInvoice::CHANNEL_DEPOT,
            'notes' => trim($this->orderNotes) !== '' ? trim($this->orderNotes) : null,
        ];

        try {
            $receiptPhotoPath = null;
            if ($this->paymentMethod === Payment::METHOD_BANK && $this->bankReceiptPhoto instanceof TemporaryUploadedFile) {
                $this->validate([
                    'bankReceiptPhoto' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
                ]);
                $receiptPhotoPath = $this->bankReceiptPhoto->store('sales-payments/receipts', 'local');
            }

            $salesService = app(DepotSalesServiceContract::class);
            $emptiesCredit = is_numeric($this->emptiesCreditEtb) && (float) $this->emptiesCreditEtb >= 0
                ? (string) Rounding::money($this->emptiesCreditEtb)
                : '0.00';

            $result = DB::transaction(function () use ($salesService, $header, $lines, $emptiesCredit, $receiptPhotoPath, $user): array {
                $order = $salesService->createOrder($header, $lines, $user);

                $invoice = $salesService->createInvoice(
                    order: $order,
                    fsNumber: trim($this->fsNumber) !== '' ? trim($this->fsNumber) : null,
                    emptiesCreditEtb: $emptiesCredit,
                    clerk: $user,
                );

                $payAmount = is_numeric($this->amountPaid) && (float) $this->amountPaid > 0
                    ? (string) Rounding::money($this->amountPaid)
                    : (string) $invoice->net_due;

                $payment = $salesService->recordPayment($invoice, [
                    'method' => $this->paymentMethod,
                    'amount' => $payAmount,
                    'bank_account_id' => $this->paymentMethod === Payment::METHOD_BANK ? $this->bankAccountId : null,
                    'transaction_ref' => $this->paymentMethod === Payment::METHOD_BANK && trim($this->transactionRef) !== ''
                        ? trim($this->transactionRef)
                        : null,
                    'receipt_photo' => $receiptPhotoPath,
                ], $user);

                return [
                    'order' => $order,
                    'invoice' => $invoice,
                    'payment' => $payment,
                ];
            });

            /** @var SalesInvoice $invoice */
            $invoice = $result['invoice'];
            /** @var Payment $payment */
            $payment = $result['payment'];

            $this->completedSale = [
                'order_no' => $result['order']->order_no,
                'invoice_id' => $invoice->id,
                'invoice_no' => $invoice->invoice_no,
                'fs_number' => $invoice->fs_number,
                'payment_no' => $payment->payment_no,
                'payment_method' => $payment->method,
                'payment_status' => $payment->status,
                'amount_paid' => (string) $payment->amount,
                'net_due' => (string) $invoice->net_due,
            ];

            $this->cart = [];
            $this->selectedCustomerId = null;
            $this->walkInName = '';
            $this->walkInIdNumber = '';
            $this->emptiesCreditEtb = '0.00';
            $this->fsNumber = '';
            $this->bankAccountId = null;
            $this->transactionRef = '';
            $this->bankReceiptPhoto = null;
            $this->orderNotes = '';
            $this->amountPaid = '';
            $this->step = 1;

            Notification::make()
                ->title("Sale Completed — {$invoice->invoice_no}")
                ->body("Payment {$payment->payment_no} (ETB {$payment->amount} via {$payment->method}) recorded.")
                ->success()
                ->send();
        } catch (Throwable $e) {
            Notification::make()
                ->title('Could not complete sale')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    public function startNewSale(): void
    {
        $this->completedSale = null;
        $this->step = 1;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('quickAddCustomer')
                ->label('Quick Add Customer')
                ->icon('heroicon-o-user-plus')
                ->color('primary')
                ->modalHeading('Quick Add Customer')
                ->modalDescription('Create a new customer for this branch and immediately continue selling.')
                ->modalSubmitActionLabel('Save & Continue Selling')
                ->form([
                    TextInput::make('name')
                        ->label('Customer / Shop Name')
                        ->required()
                        ->maxLength(200)
                        ->live(onBlur: true)
                        ->afterStateUpdated(static function (?string $state, Get $get, Set $set): void {
                            if (blank($state) || filled($get('code'))) {
                                return;
                            }

                            $set('code', CodeGenerator::fromName($state, 60, 'customers'));
                        }),
                    TextInput::make('code')
                        ->label('Customer Code')
                        ->required()
                        ->maxLength(60)
                        ->helperText('Auto-generated from name. You can edit it if needed.'),
                    TextInput::make('phone')
                        ->label('Phone Number')
                        ->tel()
                        ->maxLength(40),
                    TextInput::make('license_no')
                        ->label('Business Licence No')
                        ->maxLength(100),
                    TextInput::make('id_number')
                        ->label('ID Number')
                        ->maxLength(80),
                    TextInput::make('address')
                        ->label('Address / Area')
                        ->maxLength(255),
                ])
                ->action(function (array $data): void {
                    $branchId = (int) (app(BranchContextContract::class)->currentBranchId() ?? 0);
                    if ($branchId <= 0) {
                        Notification::make()
                            ->title('Select a specific branch first')
                            ->body('Switch from Consolidated mode to an active branch before adding a customer.')
                            ->danger()
                            ->send();

                        return;
                    }

                    $name = trim((string) $data['name']);
                    $code = trim((string) ($data['code'] ?? ''));
                    if ($code === '') {
                        $code = CodeGenerator::fromName($name, 60, 'customers');
                    }

                    // Ensure code uniqueness within the active branch
                    if (DB::table('customers')->where('branch_id', $branchId)->where('code', $code)->exists()) {
                        $code = CodeGenerator::fromName($name, 60, 'customers');
                    }

                    /** @var Customer $customer */
                    $customer = Customer::withoutGlobalScopes()->create([
                        'branch_id' => $branchId,
                        'code' => $code,
                        'name' => $name,
                        'type' => Customer::TYPE_ACCOUNT,
                        'phone' => isset($data['phone']) && trim((string) $data['phone']) !== '' ? trim((string) $data['phone']) : null,
                        'license_no' => isset($data['license_no']) && trim((string) $data['license_no']) !== '' ? trim((string) $data['license_no']) : null,
                        'id_number' => isset($data['id_number']) && trim((string) $data['id_number']) !== '' ? trim((string) $data['id_number']) : null,
                        'address' => isset($data['address']) && trim((string) $data['address']) !== '' ? trim((string) $data['address']) : null,
                        'status' => Customer::STATUS_ACTIVE,
                        'credit_limit' => '0.00',
                        'terms_days' => 0,
                    ]);

                    $this->customerType = 'registered';
                    $this->selectedCustomerId = $customer->id;
                    $this->customerSearch = '';

                    if ($this->step === 2 && $this->cart !== []) {
                        $this->goToStep(3);
                    }

                    Notification::make()
                        ->title("Customer {$customer->name} ({$customer->code}) added")
                        ->body('Customer has been selected so you can continue selling right away.')
                        ->success()
                        ->send();
                }),
            Action::make('recordPayment')
                ->label('Pay Existing Invoice (F2)')
                ->icon('heroicon-o-banknotes')
                ->color('gray')
                ->form(function (): array {
                    $branchId = (int) (app(BranchContextContract::class)->currentBranchId() ?? 0);

                    return [
                        Select::make('invoice_id')
                            ->label('Invoice # / FS #')
                            ->options(fn (): array => SalesInvoice::withoutGlobalScopes()
                                ->where('branch_id', $branchId)
                                ->whereIn('status', [SalesInvoice::STATUS_DRAFT, SalesInvoice::STATUS_POSTED])
                                ->orderByDesc('id')
                                ->limit(50)
                                ->get()
                                ->mapWithKeys(static fn (SalesInvoice $inv): array => [
                                    $inv->id => "{$inv->invoice_no} (Due: {$inv->net_due} ETB)",
                                ])
                                ->all())
                            ->searchable()
                            ->required(),
                        Select::make('method')
                            ->label('Payment Method (No Mobile Money)')
                            ->options([
                                Payment::METHOD_CASH => 'Cash',
                                Payment::METHOD_BANK => 'Bank Transfer (Finance confirms)',
                                Payment::METHOD_CHEQUE => 'Cheque (Approved accounts only)',
                                Payment::METHOD_PREPAID => 'Prepaid Balance',
                                Payment::METHOD_CREDIT => 'Credit (Within limit)',
                            ])
                            ->default(Payment::METHOD_CASH)
                            ->required(),
                        TextInput::make('amount')->label('Amount (ETB)')->numeric()->required(),
                        Select::make('bank_account_id')
                            ->label('Bank Account (required for Bank)')
                            ->options(fn (): array => DB::table('bank_accounts')
                                ->where('branch_id', $branchId)
                                ->where('is_active', true)
                                ->pluck('account_name', 'id')
                                ->map(static fn (mixed $v): string => (string) $v)
                                ->all())
                            ->nullable(),
                        TextInput::make('transaction_ref')->label('Bank Transaction Ref')->maxLength(100),
                        FileUpload::make('receipt_photo')
                            ->label('Bank Receipt Picture (Optional)')
                            ->disk('local')
                            ->directory('sales-payments/receipts')
                            ->visibility('private')
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                            ->maxSize(5120)
                            ->nullable(),
                    ];
                })
                ->action(function (array $data): void {
                    $user = auth()->user();
                    if (! $user instanceof User) {
                        return;
                    }

                    /** @var SalesInvoice $invoice */
                    $invoice = SalesInvoice::withoutGlobalScopes()->findOrFail((int) $data['invoice_id']);

                    $payment = app(DepotSalesServiceContract::class)->recordPayment($invoice, [
                        'method' => (string) $data['method'],
                        'amount' => (string) $data['amount'],
                        'bank_account_id' => isset($data['bank_account_id']) && $data['bank_account_id'] !== '' ? (int) $data['bank_account_id'] : null,
                        'transaction_ref' => isset($data['transaction_ref']) ? (string) $data['transaction_ref'] : null,
                        'receipt_photo' => isset($data['receipt_photo']) && is_string($data['receipt_photo']) ? $data['receipt_photo'] : null,
                    ], $user);

                    Notification::make()
                        ->title("Payment {$payment->payment_no} recorded ({$payment->status})")
                        ->body("{$payment->amount} ETB via {$payment->method}")
                        ->success()
                        ->send();
                }),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $branchId = (int) (app(BranchContextContract::class)->currentBranchId() ?? 0);

        $invoices = $branchId > 0
            ? SalesInvoice::withoutGlobalScopes()
                ->where('branch_id', $branchId)
                ->when(trim($this->barcodeQuery) !== '', function ($q): void {
                    $term = '%'.trim($this->barcodeQuery).'%';
                    $q->where(static function ($sub) use ($term): void {
                        $sub->where('invoice_no', 'like', $term)
                            ->orWhere('fs_number', 'like', $term)
                            ->orWhere('walk_in_id_number', 'like', $term);
                    });
                })
                ->orderByDesc('id')
                ->limit(15)
                ->get()
            : collect();

        $uncollected = $branchId > 0
            ? app(DepotSalesServiceContract::class)->uncollectedPaidOrders($branchId)
            : [];

        $term = trim($this->barcodeQuery);
        $products = DB::table('products')
            ->where('status', 'active')
            ->when($term !== '', static function ($q) use ($term): void {
                $like = '%'.$term.'%';
                $q->where(static function ($sub) use ($like): void {
                    $sub->where('code', 'like', $like)
                        ->orWhere('name', 'like', $like)
                        ->orWhere('brand', 'like', $like)
                        ->orWhere('pack_size', 'like', $like);
                });
            })
            ->when($this->stockFilter === 'returnable', static fn ($q) => $q->where('is_returnable', true))
            ->orderBy('code')
            ->limit(100)
            ->get(['id', 'code', 'name', 'brand', 'pack_size', 'units_per_case', 'is_returnable']);

        $stockByProduct = $branchId > 0 && $products->isNotEmpty()
            ? DB::table('stock_balances')
                ->where('branch_id', $branchId)
                ->where('status', 'available')
                ->whereIn('product_id', $products->pluck('id')->all())
                ->groupBy('product_id')
                ->selectRaw('product_id, SUM(quantity_units) as available_units')
                ->pluck('available_units', 'product_id')
                ->all()
            : [];

        $now = CarbonImmutable::now('Africa/Addis_Ababa');
        $priceResolver = app(PriceResolverContract::class);
        $customerObj = $this->resolveSelectedCustomerObject($branchId);

        $productList = $products->map(static function (object $p) use ($stockByProduct, $priceResolver, $customerObj, $now): array {
            $units = (int) ($stockByProduct[$p->id] ?? 0);
            $upc = max(1, (int) $p->units_per_case);
            $priceInclVat = null;

            try {
                $resolved = $priceResolver->resolveById((int) $p->id, $customerObj, 1, 'standard', $now);
                $vat = $resolved->pricePreVat->multipliedBy($resolved->vatRatePct)->dividedBy(100, 6, RoundingMode::HalfUp);
                $priceInclVat = (string) Rounding::money($resolved->pricePreVat->plus($vat));
            } catch (Throwable) {
                $priceInclVat = null;
            }

            return [
                'id' => (int) $p->id,
                'code' => (string) $p->code,
                'name' => (string) $p->name,
                'brand' => (string) $p->brand,
                'pack_size' => (string) $p->pack_size,
                'units_per_case' => $upc,
                'is_returnable' => (bool) $p->is_returnable,
                'available_cases' => intdiv($units, $upc),
                'available_loose' => $units % $upc,
                'price_incl_vat' => $priceInclVat,
            ];
        })->when(
            $this->stockFilter === 'in_stock',
            static fn ($col) => $col->filter(static fn (array $p): bool => $p['available_cases'] > 0 || $p['available_loose'] > 0),
        )->values()->all();

        $customers = $branchId > 0
            ? DB::table('customers')
                ->where('branch_id', $branchId)
                ->when(trim($this->customerSearch) !== '', function ($q): void {
                    $like = '%'.trim($this->customerSearch).'%';
                    $q->where(static function ($sub) use ($like): void {
                        $sub->where('name', 'like', $like)
                            ->orWhere('code', 'like', $like)
                            ->orWhere('phone', 'like', $like)
                            ->orWhere('license_no', 'like', $like);
                    });
                })
                ->orderBy('name')
                ->limit(40)
                ->get(['id', 'code', 'name', 'phone', 'license_no', 'status', 'credit_limit'])
            : collect();

        $customerCheck = null;
        if ($branchId > 0 && $this->customerType === 'registered' && $this->selectedCustomerId !== null) {
            try {
                $customerCheck = app(DepotSalesServiceContract::class)->customerCheck($branchId, $this->selectedCustomerId);
            } catch (Throwable) {
                $customerCheck = null;
            }
        }

        $bankAccounts = $branchId > 0
            ? DB::table('bank_accounts')
                ->where('branch_id', $branchId)
                ->where('is_active', true)
                ->orderBy('account_name')
                ->get(['id', 'account_name', 'account_no'])
            : collect();

        $cartSummary = $this->calculateCartTotals();

        return [
            'branchId' => $branchId,
            'invoices' => $invoices,
            'uncollected' => $uncollected,
            'products' => $productList,
            'customers' => $customers,
            'customerCheck' => $customerCheck,
            'bankAccounts' => $bankAccounts,
            'cartItems' => $cartSummary['items'],
            'cartTotals' => $cartSummary,
        ];
    }

    /**
     * @return array{
     *     items: list<array<string, mixed>>,
     *     total_cases: int,
     *     goods_incl_vat: string,
     *     deposit_total: string,
     *     empties_credit: string,
     *     net_due: string,
     * }
     */
    private function calculateCartTotals(): array
    {
        if ($this->cart === []) {
            return [
                'items' => [],
                'total_cases' => 0,
                'goods_incl_vat' => '0.00',
                'deposit_total' => '0.00',
                'empties_credit' => '0.00',
                'net_due' => '0.00',
            ];
        }

        $branchId = (int) (app(BranchContextContract::class)->currentBranchId() ?? 0);
        $now = CarbonImmutable::now('Africa/Addis_Ababa');
        $priceResolver = app(PriceResolverContract::class);
        $depositResolver = app(DepositResolverContract::class);
        $customerObj = $this->resolveSelectedCustomerObject($branchId);

        $productRows = DB::table('products')
            ->whereIn('id', array_keys($this->cart))
            ->get(['id', 'code', 'name', 'pack_size', 'units_per_case', 'is_returnable'])
            ->keyBy('id');

        $items = [];
        $totalCases = 0;
        $goodsInclVat = BigDecimal::of('0.00');
        $depositTotal = BigDecimal::of('0.00');

        foreach ($this->cart as $productId => $qtyCases) {
            $qty = max(0, (int) $qtyCases);
            $prod = $productRows->get($productId);
            if ($qty <= 0 || $prod === null) {
                continue;
            }

            $totalCases += $qty;
            $lineGoods = BigDecimal::of('0.00');
            $unitIncl = '0.00';

            try {
                $resolved = $priceResolver->resolveById((int) $prod->id, $customerObj, $qty, 'standard', $now);
                $linePre = Rounding::money($resolved->pricePreVat->multipliedBy($qty));
                $lineVat = Rounding::money($linePre->multipliedBy($resolved->vatRatePct)->dividedBy(100, 6, RoundingMode::HalfUp));
                $lineGoods = Rounding::money($linePre->plus($lineVat));
                $unitVat = $resolved->pricePreVat->multipliedBy($resolved->vatRatePct)->dividedBy(100, 6, RoundingMode::HalfUp);
                $unitIncl = (string) Rounding::money($resolved->pricePreVat->plus($unitVat));
            } catch (Throwable) {
                $lineGoods = BigDecimal::of('0.00');
            }

            $lineDeposit = BigDecimal::of('0.00');
            if ((bool) $prod->is_returnable) {
                try {
                    $dep = $depositResolver->resolve((int) $prod->id, $qty, $now);
                    $lineDeposit = Rounding::money($dep->grossTotal);
                } catch (Throwable) {
                    $lineDeposit = BigDecimal::of('0.00');
                }
            }

            $goodsInclVat = $goodsInclVat->plus($lineGoods);
            $depositTotal = $depositTotal->plus($lineDeposit);

            $items[] = [
                'id' => (int) $prod->id,
                'code' => (string) $prod->code,
                'name' => (string) $prod->name,
                'pack_size' => (string) $prod->pack_size,
                'qty_cases' => $qty,
                'unit_price_incl_vat' => $unitIncl,
                'line_total' => (string) Rounding::money($lineGoods),
                'line_deposit' => (string) Rounding::money($lineDeposit),
            ];
        }

        $emptiesCredit = is_numeric($this->emptiesCreditEtb) && (float) $this->emptiesCreditEtb >= 0
            ? Rounding::money($this->emptiesCreditEtb)
            : BigDecimal::of('0.00');

        $netDue = Rounding::money($goodsInclVat->plus($depositTotal)->minus($emptiesCredit));
        if ($netDue->isNegative()) {
            $netDue = BigDecimal::of('0.00');
        }

        return [
            'items' => $items,
            'total_cases' => $totalCases,
            'goods_incl_vat' => (string) Rounding::money($goodsInclVat),
            'deposit_total' => (string) Rounding::money($depositTotal),
            'empties_credit' => (string) $emptiesCredit,
            'net_due' => (string) $netDue,
        ];
    }

    private function resolveSelectedCustomerObject(int $branchId): ?object
    {
        if ($branchId <= 0 || $this->customerType !== 'registered' || $this->selectedCustomerId === null) {
            return null;
        }

        $customerObj = DB::table('customers')
            ->where('id', $this->selectedCustomerId)
            ->where('branch_id', $branchId)
            ->first();

        if ($customerObj !== null && ($customerObj->price_tier_id ?? null) !== null) {
            $tierCode = DB::table('price_lists')->where('id', $customerObj->price_tier_id)->value('tier_code');
            if ($tierCode !== null) {
                $customerObj->tier_code = (string) $tierCode;
            }
        }

        return $customerObj;
    }

    private function availableCasesForProduct(int $productId): int
    {
        $branchId = (int) (app(BranchContextContract::class)->currentBranchId() ?? 0);
        if ($branchId <= 0) {
            return 0;
        }

        $upc = (int) (DB::table('products')->where('id', $productId)->value('units_per_case') ?? 0);
        if ($upc <= 0) {
            return 0;
        }

        $units = (int) DB::table('stock_balances')
            ->where('branch_id', $branchId)
            ->where('product_id', $productId)
            ->where('status', 'available')
            ->sum('quantity_units');

        return intdiv(max(0, $units), $upc);
    }
}
