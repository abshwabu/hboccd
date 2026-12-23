<?php

namespace App\Modules\Purchasing\Filament\Resources\SupplierPaymentResource\Pages;

use App\Models\User;
use App\Modules\Purchasing\Contracts\SupplierPaymentServiceContract;
use App\Modules\Purchasing\Filament\Resources\SupplierPaymentResource;
use App\Modules\Purchasing\Models\SupplierInvoice;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateSupplierPayment extends CreateRecord
{
    protected static string $resource = SupplierPaymentResource::class;

    public function mount(): void
    {
        parent::mount();

        $invoiceId = request()->integer('supplier_invoice_id');
        if ($invoiceId > 0) {
            $prefill = SupplierPaymentResource::prefillDataFromInvoice($invoiceId);
            if ($prefill !== []) {
                $this->form->fill($prefill);
            }
        }
    }

    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();

        /** @var SupplierInvoice $invoice */
        $invoice = SupplierInvoice::withoutGlobalScopes()->findOrFail((int) $data['supplier_invoice_id']);

        $payment = app(SupplierPaymentServiceContract::class)->create(
            invoice: $invoice,
            method: (string) $data['method'],
            bankAccountId: isset($data['bank_account_id']) && $data['bank_account_id'] !== '' ? (int) $data['bank_account_id'] : null,
            transactionRef: isset($data['transaction_ref']) && trim((string) $data['transaction_ref']) !== '' ? trim((string) $data['transaction_ref']) : null,
            creator: $user,
            notes: isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
        );

        if (isset($data['receipt_photo']) && is_string($data['receipt_photo']) && $data['receipt_photo'] !== '') {
            $payment->forceFill(['receipt_photo' => $data['receipt_photo']])->save();
        }

        return $payment;
    }
}
