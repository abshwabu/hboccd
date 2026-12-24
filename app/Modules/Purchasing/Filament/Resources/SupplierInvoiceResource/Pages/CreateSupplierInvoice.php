<?php

namespace App\Modules\Purchasing\Filament\Resources\SupplierInvoiceResource\Pages;

use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Contracts\DocumentNumberContract;
use App\Modules\Core\Services\WorkflowNotificationService;
use App\Modules\Purchasing\Contracts\SupplierInvoiceServiceContract;
use App\Modules\Purchasing\Filament\Resources\SupplierInvoiceResource;
use App\Modules\Purchasing\Models\SupplierInvoice;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Throwable;

class CreateSupplierInvoice extends CreateRecord
{
    protected static string $resource = SupplierInvoiceResource::class;

    public function mount(): void
    {
        parent::mount();

        $poId = request()->integer('po_id') ?: null;
        $gateLogId = request()->integer('gate_log_id') ?: null;

        if ($poId !== null || $gateLogId !== null) {
            $prefill = SupplierInvoiceResource::prefillDataFromSource($poId, $gateLogId);
            $lines = is_array($prefill['lines'] ?? null) ? $prefill['lines'] : [];
            unset($prefill['lines']);

            $this->form->fill($prefill);

            if ($lines !== []) {
                $this->data['lines'] = SupplierInvoiceResource::keyLinesForRepeater($lines);
            }
        }
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $branchId = (int) app(BranchContextContract::class)->currentBranchId();
        $data['invoice_no'] = app(DocumentNumberContract::class)->next('bottler_invoice', $branchId);
        $data['status'] = SupplierInvoice::STATUS_REGISTERED;
        $data['registered_by'] = auth()->id();

        return $data;
    }

    protected function afterCreate(): void
    {
        if ($this->record instanceof SupplierInvoice) {
            try {
                $invoice = app(SupplierInvoiceServiceContract::class)->recompute($this->record);
            } catch (Throwable $e) {
                // Clean up the incomplete invoice so the user can fix the product lines and retry
                $this->record->lines()->delete();
                $this->record->delete();
                $this->record = null;

                Notification::make()
                    ->title('Could not calculate supplier invoice')
                    ->body($e->getMessage())
                    ->danger()
                    ->persistent()
                    ->send();

                throw new Halt;
            }

            app(WorkflowNotificationService::class)->notifyRoles(
                branchId: $invoice->branch_id,
                roleNames: WorkflowNotificationService::MANAGER_AND_ADMIN_ROLES,
                title: "Supplier Invoice Ready for Approval: {$invoice->supplier_invoice_no}",
                body: "Bottler invoice {$invoice->supplier_invoice_no} (Payable ETB {$invoice->total_i}) has been registered and is ready for review & approval.",
                actionLabel: 'Review Supplier Invoices',
                actionUrl: url('/admin/supplier-invoices'),
                excludeUserId: auth()->id() !== null ? (int) auth()->id() : null,
                color: 'warning',
            );
        }
    }
}
