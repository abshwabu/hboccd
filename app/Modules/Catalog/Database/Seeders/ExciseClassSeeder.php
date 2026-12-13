<?php

namespace App\Modules\Catalog\Database\Seeders;

use App\Modules\Catalog\Models\ExciseClass;
use App\Modules\Catalog\Models\ExciseClassRate;
use Illuminate\Database\Seeder;

class ExciseClassSeeder extends Seeder
{
    public function run(): void
    {
        $classes = [
            ['code' => ExciseClass::CODE_SOFT_DRINK, 'name' => 'Soft Drinks', 'rate_pct' => '25.0000'],
            ['code' => ExciseClass::CODE_CARBONATED_WATER, 'name' => 'Carbonated Mineral Water', 'rate_pct' => '10.0000'],
            ['code' => ExciseClass::CODE_NONE, 'name' => 'No Excise', 'rate_pct' => '0.0000'],
        ];

        foreach ($classes as $item) {
            /** @var ExciseClass $class */
            $class = ExciseClass::query()->updateOrCreate(
                ['code' => $item['code']],
                ['name' => $item['name']],
            );

            ExciseClassRate::query()->firstOrCreate(
                [
                    'class_id' => $class->id,
                    'effective_from' => '2020-01-01',
                ],
                [
                    'rate_pct' => $item['rate_pct'],
                    'effective_to' => null,
                ],
            );
        }
    }
}
