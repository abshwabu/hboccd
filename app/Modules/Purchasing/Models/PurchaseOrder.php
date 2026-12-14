<?php

namespace App\Modules\Purchasing\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use App\Support\Contracts\Printable;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $po_no
 * @property int $supplier_id
 * @property int|null $plant_id
 * @property CarbonImmutable|null $order_date
 * @property string|null $load_number
 * @property string|null $fiscal_invoice_no
 * @property string $status
 * @property CarbonImmutable|null $expected_date
 * @property int|null $delivery_zone_id
 * @property string|null $bottler_order_ref
 * @property int|null $prepared_by
 * @property int|null $checked_by
 * @property CarbonInterface|null $checked_at
 * @property int|null $approved_by
 * @property CarbonInterface|null $approved_at
 * @property CarbonInterface|null $sent_at
 * @property CarbonInterface|null $confirmed_at
 * @property CarbonImmutable|null $confirmed_delivery_date
 * @property string $total_ex_vat
 * @property string $total_incl_vat
 * @property bool $is_unusual
 * @property bool $requires_gm_approval
 * @property string|null $notes
 * @property-read Collection<int, PurchaseOrderLine> $lines
 * @property-read Collection<int, PurchaseOrderEmpty> $empties
 */
class PurchaseOrder extends Model implements Printable
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_DRAFT = 'draft';

    public const string STATUS_CHECKED = 'checked';

    public const string STATUS_APPROVED = 'approved';

    public const string STATUS_SENT = 'sent';

    public const string STATUS_CONFIRMED = 'confirmed';

    public const string STATUS_PARTLY_RECEIVED = 'partly_received';

    public const string STATUS_RECEIVED = 'received';

    public const string STATUS_CLOSED = 'closed';

    public const string STATUS_CANCELLED = 'cancelled';

    /** @var list<string> */
    public const array STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_CHECKED,
        self::STATUS_APPROVED,
        self::STATUS_SENT,
        self::STATUS_CONFIRMED,
        self::STATUS_PARTLY_RECEIVED,
        self::STATUS_RECEIVED,
        self::STATUS_CLOSED,
        self::STATUS_CANCELLED,
    ];

    protected $table = 'purchase_orders';

    protected $attributes = [
        'status' => self::STATUS_DRAFT,
        'total_ex_vat' => '0.00',
        'total_incl_vat' => '0.00',
        'is_unusual' => false,
        'requires_gm_approval' => false,
    ];

    protected $fillable = [
        'branch_id',
        'po_no',
        'supplier_id',
        'plant_id',
        'order_date',
        'load_number',
        'fiscal_invoice_no',
        'status',
        'expected_date',
        'delivery_zone_id',
        'bottler_order_ref',
        'prepared_by',
        'checked_by',
        'checked_at',
        'approved_by',
        'approved_at',
        'sent_at',
        'confirmed_at',
        'confirmed_delivery_date',
        'total_ex_vat',
        'total_incl_vat',
        'is_unusual',
        'requires_gm_approval',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'immutable_date',
            'expected_date' => 'immutable_date',
            'checked_at' => 'datetime',
            'approved_at' => 'datetime',
            'sent_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'confirmed_delivery_date' => 'immutable_date',
            'total_ex_vat' => 'decimal:2',
            'total_incl_vat' => 'decimal:2',
            'is_unusual' => 'boolean',
            'requires_gm_approval' => 'boolean',
        ];
    }

    /**
     * @return HasMany<PurchaseOrderLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class);
    }

    /**
     * @return HasMany<PurchaseOrderEmpty, $this>
     */
    public function empties(): HasMany
    {
        return $this->hasMany(PurchaseOrderEmpty::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return array<string, mixed>
     */
    public function toPrintData(): array
    {
        $this->loadMissing(['lines', 'empties', 'preparer', 'checker', 'approver']);

        $supplierName = DB::table('suppliers')->where('id', $this->supplier_id)->value('name');
        $branchName = DB::table('branches')->where('id', $this->branch_id)->value('name');
        $productCodes = DB::table('products')
            ->whereIn('id', $this->lines->pluck('product_id')->all())
            ->pluck('name', 'id')
            ->all();

        return [
            'po_no' => $this->po_no,
            'branch' => $branchName,
            'supplier' => $supplierName,
            'order_date' => $this->order_date?->toDateString(),
            'expected_arrival' => $this->expected_date?->toDateString(),
            'confirmed_delivery_date' => $this->confirmed_delivery_date?->toDateString(),
            'load_number' => $this->load_number,
            'fiscal_invoice_no' => $this->fiscal_invoice_no,
            'status' => $this->status,
            'total_ex_vat' => $this->total_ex_vat,
            'total_incl_vat' => $this->total_incl_vat,
            'prepared_by' => $this->preparer?->name,
            'checked_by' => $this->checker?->name,
            'approved_by' => $this->approver?->name,
            'lines' => $this->lines->map(static fn (PurchaseOrderLine $line): array => [
                'product_id' => $line->product_id,
                'product_name' => $productCodes[$line->product_id] ?? "#{$line->product_id}",
                'qty_cases' => $line->qty_cases,
                'confirmed_cases' => $line->confirmed_cases,
                'unit_price' => $line->unit_price,
                'line_total' => $line->line_total,
                'remarks' => $line->remarks,
            ])->all(),
            'empties' => $this->empties->map(static fn (PurchaseOrderEmpty $empty): array => [
                'empty_case_product_id' => $empty->empty_case_product_id,
                'returnable_item_id' => $empty->returnable_item_id,
                'qty' => $empty->qty,
                'remarks' => $empty->remarks,
            ])->all(),
        ];
    }

    public function printTemplate(): string
    {
        return 'documents::prints.purchase-order';
    }
}
