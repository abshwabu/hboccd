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

- `layouts/document.blade.php` — shared A4 layout (header, QR, watermark, footer with printed-by/printed-at/print count and `Page x of y`).
- `components/signature-block.blade.php`, `components/checklist-table.blade.php`, `components/line-table.blade.php`, `components/empties-table.blade.php`, `components/variance-table.blade.php`, `components/photo-thumbnails.blade.php`.
- `generic.blade.php` — default fallback template for any `Printable` document.
