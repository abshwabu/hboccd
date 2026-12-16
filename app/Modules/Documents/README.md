# Documents Module (Module 17 — Printable Documents)

## Responsibility

Produces A4 PDF versions of every business form implementing `App\Support\Contracts\Printable` using DomPDF, with consistent company/branch headers, document numbers, offline-safe deep-link QR codes, reusable Blade components, `print_logs` tracking, `COPY` watermarks on reprints, and frozen-payload immutability so reprints never change.

## Tables

| Table | Purpose |
| --- | --- |
| `print_logs` | Tracks every document print (`document_type`, `document_id`, `user_id`, `printed_at`, `copy_number`, `frozen_payload`) |

## Services & Contracts

- `Contracts\DocumentPrinterContract` / `Services\DocumentPrinterService`: renders any `Printable` Eloquent model to A4 PDF (portrait or landscape), freezes print data on first print, applies `COPY` watermark when `copy_number > 1`, and records `PrintLog`.
- `Services\QrCodeGenerator`: generates offline-safe SVG data-URI QR codes encoding document deep-links.

## Templates & Reusable Components (`Resources/views`, namespace `documents::`)

- `layouts/document.blade.php` — shared A4 layout (header, QR, watermark, footer with printed-by/printed-at/print count and `Page x of y`, plus multi-page table pagination with `thead { display: table-header-group }`, `tfoot { display: table-row-group }`, and `page-break-inside: avoid` on rows and signature blocks).
- `components/signature-block.blade.php`, `components/checklist-table.blade.php`, `components/line-table.blade.php`, `components/empties-table.blade.php`, `components/variance-table.blade.php`, `components/photo-thumbnails.blade.php`.
- `generic.blade.php` — default fallback template for any `Printable` document.
- **26 Dedicated Form Templates (`templates/*.blade.php`, indexed by `DocumentTemplateCatalog`)**:
  1. `purchase-order`
  2. `goods-receipt-note` (4 signature blocks: driver, storekeeper, supervisor, gate officer)
  3. `gate-log`, `gate-pass`
  4. `supplier-claim`, `supplier-credit-note-register`
  5. `empties-receipt`
  6. `stock-count-sheet` (blind — no system qty), `count-variance-sheet`, `stock-adjustment-request`, `destruction-certificate` (2 witness blocks), `quarantine-decision`
  7. `pick-list`, `dispatch-sheet` (seal & joint-count), `delivery-note`
  8. `customer-invoice` (3 line types, FS number, empties owed), `customer-statement`, `empties-return-slip`
  9. `stock-transfer`
  10. `van-settlement` (stock, empties, cash/bank, variance, 4 sign-offs)
  11. `depot-day-closing` (checklist & signatures)
  12. `payment-voucher`, `cheque-register`, `payslip`, `payroll-register`, `vehicle-inspection`

## Routes & QR Deep-Link Resolution

- `GET /admin/documents/{type}/{id}` (`documents.resolve`, middleware `web`, `auth`): permission-checked deep-link encoded in every printable document's QR code.

## Permissions & Settings

- Uses `reporting.reports.view` (and owner-module document permissions) for QR deep-link resolution and printing.
- No module-specific settings keys; currency (`ETB`) and branding (`Haji Buno OCCD`) are standardized across all forms.
