<?php

namespace App\Modules\Catalog\Contracts;

use App\Modules\Catalog\DTOs\SupplierInvoiceLineInput;
use App\Modules\Catalog\DTOs\SupplierInvoiceResult;
use Brick\Math\BigDecimal;
use Carbon\CarbonInterface;

interface SupplierInvoiceCalculatorContract
{
    /**
     * @param  list<SupplierInvoiceLineInput>  $lines
     * @param  array{
     *     date?: CarbonInterface|string|null,
     *     vat_rate?: BigDecimal|int|string,
     *     withholding_rate?: BigDecimal|int|string,
     *     bottler_totals?: array<string, BigDecimal|int|string>,
     * }  $options
     */
    public function calculate(array $lines, array $options = []): SupplierInvoiceResult;
}
