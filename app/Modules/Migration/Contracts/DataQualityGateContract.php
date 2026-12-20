<?php

namespace App\Modules\Migration\Contracts;

interface DataQualityGateContract
{
    /**
     * Run all pre-go-live master data quality checks for a branch.
     *
     * @return array{
     *     passed: bool,
     *     issues: list<array{code: string, severity: 'error'|'warning', entity: string, message: string}>
     * }
     */
    public function runMasterDataChecks(int $branchId): array;

    /**
     * Run all 5 opening-balance subledger-to-GL cross-checks for a branch.
     *
     * @return array{
     *     passed: bool,
     *     checks: array<string, array{passed: bool, subledger: string, gl: string, variance: string}>
     * }
     */
    public function runOpeningBalanceCrossChecks(int $branchId): array;
}
