<?php

namespace App\Modules\Core\Database\Seeders;

use App\Modules\Core\Models\Branch;
use Illuminate\Database\Seeder;

class BranchSeeder extends Seeder
{
    public function run(): void
    {
        $branches = [
            ['code' => 'SHA', 'name' => 'Shashemene', 'is_active' => true],
            ['code' => 'KOF', 'name' => 'Kofele', 'is_active' => true],
        ];

        foreach ($branches as $branch) {
            Branch::query()->updateOrCreate(
                ['code' => $branch['code']],
                ['name' => $branch['name'], 'is_active' => $branch['is_active']],
            );
        }
    }
}
