<?php

namespace App\Modules\Migration\Database\Seeders;

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Seeds a dedicated Training Demo branch (code: TRN) with realistic sample users,
 * customers, and vehicles for staff onboarding without affecting production branches.
 */
class TrainingDemoBranchSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            BranchSeeder::class,
            RolesAndPermissionsSeeder::class,
            DocumentSequenceSeeder::class,
            CatalogDemoSeeder::class,
        ]);

        $trnId = DB::table('branches')->where('code', 'TRN')->value('id');
        if (! is_numeric($trnId)) {
            $trnId = DB::table('branches')->insertGetId([
                'code' => 'TRN',
                'name' => 'Training Demo Branch',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $trainingBranchId = (int) $trnId;

        $roleUsers = [
            ['email' => 'owner@training.hboccd.test', 'name' => 'Training Owner', 'role' => 'Owner/General Manager', 'global' => true],
            ['email' => 'manager@training.hboccd.test', 'name' => 'Training Branch Manager', 'role' => 'Branch Manager', 'global' => false],
            ['email' => 'storekeeper@training.hboccd.test', 'name' => 'Training Storekeeper', 'role' => 'Storekeeper', 'global' => false],
            ['email' => 'cashier@training.hboccd.test', 'name' => 'Training Cashier', 'role' => 'Cashier', 'global' => false],
            ['email' => 'finance@training.hboccd.test', 'name' => 'Training Finance Officer', 'role' => 'Finance Officer', 'global' => false],
            ['email' => 'salesman@training.hboccd.test', 'name' => 'Training Van Salesman', 'role' => 'Van Salesman', 'global' => false],
        ];

        foreach ($roleUsers as $spec) {
            /** @var User $user */
            $user = User::query()->firstOrCreate(
                ['email' => $spec['email']],
                [
                    'name' => $spec['name'],
                    'password' => Hash::make('Training123!'),
                    'is_active' => true,
                ],
            );

            $roleId = DB::table('roles')->where('name', $spec['role'])->value('id');
            if (is_numeric($roleId)) {
                DB::table('role_assignments')->updateOrInsert(
                    [
                        'user_id' => $user->id,
                        'role_id' => (int) $roleId,
                        'branch_id' => $spec['global'] ? null : $trainingBranchId,
                    ],
                    ['created_at' => now(), 'updated_at' => now()],
                );
            }
        }

        // Seed 2 training customers
        foreach ([
            ['code' => 'TRN-CUST-001', 'name' => 'Demo Supermart', 'credit_limit' => '50000.00', 'terms_days' => 14],
            ['code' => 'TRN-CUST-002', 'name' => 'Demo Hotel & Cafe', 'credit_limit' => '25000.00', 'terms_days' => 7],
        ] as $cust) {
            DB::table('customers')->updateOrInsert(
                ['branch_id' => $trainingBranchId, 'code' => $cust['code']],
                [
                    'name' => $cust['name'],
                    'type' => 'account',
                    'credit_limit' => $cust['credit_limit'],
                    'terms_days' => $cust['terms_days'],
                    'status' => 'active',
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
        }

        // Seed 1 training vehicle
        DB::table('vehicles')->updateOrInsert(
            ['branch_id' => $trainingBranchId, 'plate' => 'ET-TRN-001'],
            [
                'type' => 'van',
                'make_model' => 'Isuzu NPR (Training)',
                'capacity_units' => 3600,
                'capacity_kg' => '4500.00',
                'weight_limit_kg' => '5000.00',
                'odometer_km' => 10000,
                'insurance_expires_on' => now()->addYear()->toDateString(),
                'roadworthiness_expires_on' => now()->addYear()->toDateString(),
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );
    }
}
