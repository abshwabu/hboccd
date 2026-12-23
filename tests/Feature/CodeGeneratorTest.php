<?php

use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Support\CodeGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('CodeGenerator generates uppercase slugified codes, enforces max length, and suffixes duplicates', function (): void {
    $this->seed(BranchSeeder::class);

    expect(CodeGenerator::fromName('Hawassa Main Depot', 40))
        ->toBe('HAWASSA-MAIN-DEPOT');

    expect(CodeGenerator::fromName('Seal Intact & Clean?', 64, null, 'key', '_', false))
        ->toBe('seal_intact_clean');

    $longCode = CodeGenerator::fromName('Very Long Branch Name That Exceeds Sixteen Chars', 16);
    expect(strlen($longCode))->toBeLessThanOrEqual(16);

    DB::table('branches')->insert([
        'code' => 'ADAMA-HUB',
        'name' => 'Adama Hub',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(CodeGenerator::fromName('Adama Hub', 16, 'branches'))
        ->toBe('ADAMA-HUB-2');
});
