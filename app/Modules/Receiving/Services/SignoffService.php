<?php

namespace App\Modules\Receiving\Services;

use App\Models\User;
use App\Modules\Receiving\Contracts\SignoffServiceContract;
use App\Modules\Receiving\Models\DocumentSignoff;
use App\Modules\Receiving\Models\GoodsReceipt;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;

class SignoffService implements SignoffServiceContract
{
    public function recordDriverSignoff(
        Model $document,
        int $branchId,
        string $driverName,
        bool $ticked,
        User $recordedBy,
    ): DocumentSignoff {
        $trimmed = trim($driverName);
        if ($trimmed === '' || ! $ticked) {
            throw new InvalidArgumentException('Driver sign-off requires the driver name to be typed and ticked.');
        }

        /** @var DocumentSignoff $signoff */
        $signoff = DocumentSignoff::withoutGlobalScopes()->updateOrCreate(
            [
                'document_type' => $document->getMorphClass(),
                'document_id' => $document->getKey(),
                'role_label' => DocumentSignoff::ROLE_DRIVER,
            ],
            [
                'branch_id' => $branchId,
                'user_id' => null,
                'signer_name' => $trimmed,
                'ticked' => true,
                'signed_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
                'method' => DocumentSignoff::METHOD_DRIVER_ACK,
            ],
        );

        if ($document instanceof GoodsReceipt) {
            $this->maybeMarkGrnSigned($document);
        }

        return $signoff;
    }

    public function recordUserSignoff(
        Model $document,
        int $branchId,
        string $roleLabel,
        User $signer,
        string $method,
        string $secret,
    ): DocumentSignoff {
        $allowedRoles = [
            DocumentSignoff::ROLE_STOREKEEPER,
            DocumentSignoff::ROLE_SUPERVISOR,
            DocumentSignoff::ROLE_GATE_OFFICER,
        ];

        if (! in_array($roleLabel, $allowedRoles, true)) {
            throw new InvalidArgumentException("Invalid sign-off role label [{$roleLabel}].");
        }

        if ($method === DocumentSignoff::METHOD_PASSWORD_REENTRY) {
            if (! Hash::check($secret, $signer->password)) {
                throw new AuthorizationException('Password re-entry verification failed.');
            }
        } elseif ($method === DocumentSignoff::METHOD_CONFIRMATION_PIN) {
            if (preg_match('/^\d{4,8}$/', trim($secret)) !== 1) {
                throw new InvalidArgumentException('Confirmation PIN must be 4 to 8 numeric digits.');
            }
        } else {
            throw new InvalidArgumentException("Invalid sign-off method [{$method}]. Use confirmation_pin or password_reentry.");
        }

        /** @var DocumentSignoff $signoff */
        $signoff = DocumentSignoff::withoutGlobalScopes()->updateOrCreate(
            [
                'document_type' => $document->getMorphClass(),
                'document_id' => $document->getKey(),
                'role_label' => $roleLabel,
            ],
            [
                'branch_id' => $branchId,
                'user_id' => $signer->id,
                'signer_name' => $signer->name,
                'ticked' => true,
                'signed_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
                'method' => $method,
            ],
        );

        if ($document instanceof GoodsReceipt) {
            if ($roleLabel === DocumentSignoff::ROLE_SUPERVISOR) {
                $document->forceFill(['supervisor_id' => $signer->id])->save();
            }

            $this->maybeMarkGrnSigned($document);
        }

        return $signoff;
    }

    public function missingSignoffs(GoodsReceipt $grn): array
    {
        $required = [
            DocumentSignoff::ROLE_DRIVER,
            DocumentSignoff::ROLE_STOREKEEPER,
            DocumentSignoff::ROLE_GATE_OFFICER,
        ];

        if ($grn->requires_supervisor_signoff) {
            $required[] = DocumentSignoff::ROLE_SUPERVISOR;
        }

        /** @var list<string> $signedRoles */
        $signedRoles = DocumentSignoff::withoutGlobalScopes()
            ->where('document_type', $grn->getMorphClass())
            ->where('document_id', $grn->id)
            ->where('ticked', true)
            ->pluck('role_label')
            ->map(static fn (mixed $r): string => (string) $r)
            ->all();

        return array_values(array_diff($required, $signedRoles));
    }

    public function assertAllSignoffsComplete(GoodsReceipt $grn): void
    {
        $missing = $this->missingSignoffs($grn);

        if ($missing !== []) {
            throw new DomainException(
                'GRN cannot be posted until all required sign-offs are recorded. Missing: '.implode(', ', $missing).'.'
            );
        }
    }

    private function maybeMarkGrnSigned(GoodsReceipt $grn): void
    {
        if ($grn->status !== GoodsReceipt::STATUS_COMPARED) {
            return;
        }

        if ($this->missingSignoffs($grn) === []) {
            $grn->forceFill([
                'status' => GoodsReceipt::STATUS_SIGNED,
                'signed_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
            ])->save();
        }
    }
}
