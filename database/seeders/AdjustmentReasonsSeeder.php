<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AdjustmentReasonsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('adjustment_reasons')->insert([
            [
                'code'          => 'THEFT',
                'name'          => 'Theft / Loss',
                'description'   => 'Missing items - possible theft or internal loss',
                'isNegative'   => true,
            ],
            [
                'code'          => 'DAMAGE',
                'name'          => 'Damage / Broken',
                'description'   => 'Item damaged (broken clasp, torn fabric, etc.)',
                'isNegative'   => true,
            ],
            [
                'code'          => 'MISC',
                'name'          => 'Physical Count Variance',
                'description'   => 'Difference found during stock count',
                'isNegative'   => true,
            ],
            [
                'code'          => 'FOUND',
                'name'          => 'Found Extra / Over-received',
                'description'   => 'Extra items discovered',
                'isNegative'   => false,
            ],
            [
                'code'          => 'WASTE',
                'name'          => 'Waste / Sample',
                'description'   => 'Used as sample, promo, internal waste',
                'isNegative'   => true,
            ],
            [
                'code'          => 'DAMAGED_RECEIVE',
                'name'          => 'Damaged on Arrival',
                'description'   => 'Supplier fault - damaged during shipping',
                'isNegative'   => true,
            ],
        ]);
    }
}
