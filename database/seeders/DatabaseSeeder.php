<?php

namespace Database\Seeders;

use App\Modules\Catalog\Database\Seeders\ExciseClassSeeder;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Receiving\Database\Seeders\ChecklistTemplateSeeder;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            BranchSeeder::class,
            RolesAndPermissionsSeeder::class,
            SettingsSeeder::class,
            DocumentSequenceSeeder::class,
            ExciseClassSeeder::class,
            ChecklistTemplateSeeder::class,
        ]);
    }
}
