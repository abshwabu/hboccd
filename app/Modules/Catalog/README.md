# Catalog Module (Module 02 — Master Data & Price Engine)

## Responsibility

Owns the product master data, excise classes & effective-dated rates, bottler price components (`DECIMAL(18,4)` unit prices and fixed per-case service charges), returnable packaging & deposits, branch min/max stock levels, and multi-channel/tier price lists.

## Tables

| Table | Purpose |
| --- | --- |
| `product_categories` | Product classification (`full_goods`, `empty_goods`, `returnable_item`) |
| `excise_classes` | Excise tax classes (`SOFT_DRINK`, `CARBONATED_WATER`, `NONE`) |
| `excise_class_rates` | Effective-dated excise rates (`25%`, `10%`, `0%` seeded by `ExciseClassSeeder`) |
| `products` | Product SKU master (PET products have `is_returnable = false` and cannot have returnable links) |
| `product_branch_levels` | Branch-scoped (`BelongsToBranch`) min/max stock levels in integer base units |
| `price_components` | Effective-dated `bottler_unit_price` (`DECIMAL(18,4)`) and fixed `service_charge_per_case` (`DECIMAL(18,2)`) |
| `returnable_items` | Returnable packaging master (`bottle`, `crate`, `pallet`) |
| `returnable_deposits` | Effective-dated deposit amounts (`DECIMAL(18,2)`) and VAT treatment (`inclusive`, `exclusive`, `none`) |
| `returnable_links` | Links returnable full goods to returnable items (`qty_per_case`, optional `empty_case_product_id`) |
| `price_lists` | Selling price lists (`standard`, `van`, `tier` with optional `tier_code`) |
| `price_list_items` | Effective-dated `price_pre_vat` (`DECIMAL(18,4)`) by `min_qty_cases` with `proposed_by`/`approved_by` |

## Services, Contracts & DTOs

- `LandedCostCalculatorContract` / `LandedCostCalculator::forProduct($product, $date)` -> `LandedCostDTO` (`bottlerPrice`, `excise`, `serviceCharge`, `costExVat`, `vat`, `shelfPriceInclVat`).
- `SupplierInvoiceCalculatorContract` / `SupplierInvoiceCalculator::calculate($lines, $options)` -> `SupplierInvoiceResult` reproducing the exact Ethiopian OCCD `A`–`H` + `payable` formula with half-up rounding, bottler line total overrides, and difference reporting.
- `PriceResolverContract` / `PriceResolver::resolve($product, $customer, $qtyCases, $channel, $date)` -> `ResolvedPriceDTO` (priority: `van` list for van channel; otherwise customer fixed tier > standard quantity tier > standard base price; flags below-cost prices; clamps net price >= 0).
- `DepositResolverContract` / `DepositResolver::forCase($product, $date)` -> `DepositBreakdownDTO` summing linked returnable deposits (e.g. 24 bottles + 1 crate) with `inclusive`, `exclusive`, or `none` VAT treatment.
- `PromotionApplier` contract with `NoOpPromotionApplier` default (implemented by Module 12).

## Cross-Module Communication

Other modules interact with `Catalog` only through `Contracts/`, `DTOs/`, and `Events/`.
