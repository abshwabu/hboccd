# Haji Buno OCCD ERP — Go-Live Runbook & Pilot Branch Checklist

## 1. Rollout Strategy

- **Pilot Branch First**: Shashemene (`SHA`) executes this runbook end-to-end first.
- **Second Branch**: Kofele (`KOF`) repeats the exact same runbook with its own isolated branch data after Shashemene completes its parallel run and sign-off.

## 2. Freeze Date & Pre-Cutover Snapshot

1. Announce the branch cut-over date and freeze legacy postings:
   ```bash
   php artisan erp:cutover:freeze SHA --date=2026-07-01
   ```
2. Take a full database snapshot **before** loading opening balances:
   ```bash
   ./scripts/cutover-rollback.sh snapshot /backups/hboccd_pre_opening_SHA.sql
   ```

## 3. Final Physical Count

1. Complete a blind physical count of all full goods (by SKU, batch, expiry, location) and all returnable empties (good, damaged, foreign, broken).
2. Count physical cash in all cashbooks and obtain bank statements as of the cut-over date.

## 4. Import Order (Dry-Run First, Then Commit)

Upload each file via `/admin/imports` (download template -> dry-run -> resolve all errors -> commit):

1. **Master Data**:
   - `finance.accounts` (Chart of Accounts)
   - `catalog.products`, `catalog.price_components`, `catalog.price_lists`, `catalog.returnables`
   - `parties.banks_accounts`, `parties.suppliers`, `parties.routes`, `parties.reason_codes`, `parties.customers`
   - `warehouse.locations`, `hr.employees`, `fleet.vehicles`
2. **Opening Balances** (all dated the cut-over date as immutable `OpeningBalance` documents):
   - `warehouse.opening_stock`
   - `opening.customer_invoices` & `opening.customer_prepaid`
   - `opening.empties_balances` (customers & bottler)
   - `opening.supplier_balances` & `opening.supplier_claims`
   - `opening.bank_cash_balances`, `opening.employee_loans`, `opening.fixed_assets`
   - `opening.trial_balance` (must balance: debits = credits)

## 5. Verification & 4-Way SoD Sign-Off

1. Run all automated quality and GL cross-check gates:
   ```bash
   php artisan erp:cutover:check SHA
   ```
2. Verify all 5 GL cross-checks show `0.00` variance (Stock = GL `1200`, Empties = GL `1250`, AR = GL `1100`, AP = GL `2010`, Trial Balance balanced).
3. Record **four distinct** sign-offs on `cutover_signoffs` (Separation of Duties):
   - General Manager (`gm`)
   - Finance Lead (`finance`)
   - Warehouse Lead (`warehouse`)
   - Sales Lead (`sales`)
4. Open the branch for live operations:
   ```bash
   php artisan erp:cutover:open SHA
   ```

## 6. First-Week Support, Parallel Run & Daily Checks

- During the parallel run, key paper/downtime documents within **24 hours** preserving original manual numbers and dates (`downtime_entries`).
- Run daily supervisor paper-vs-system reconciliation (`parallel_run_reconciliations`) for stock cases, cash ETB, and empties cases.
- Verify `php artisan ledger:verify --branch=SHA` daily.

## 7. Rollback Procedure

If a blocking reconciliation failure is discovered before go-live:
```bash
./scripts/cutover-rollback.sh restore /backups/hboccd_pre_opening_SHA.sql
```

## 8. Pilot Branch Checklist

- [ ] Training Demo branch (`TRN`) completed by all staff roles
- [ ] Pre-opening DB snapshot verified
- [ ] All master-data & opening-balance imports committed and reconciled
- [ ] `erp:cutover:check` passes with 0 blocking errors
- [ ] 4 distinct users signed off (GM, Finance, Warehouse, Sales)
- [ ] `erp:cutover:open` executed and Day-1 parallel run reconciled
