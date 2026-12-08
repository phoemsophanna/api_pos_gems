<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class IncomeExpenseReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('isActive')->default(true);
            $table->bigInteger('warehouseId')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('storeId')->nullable();
            $table->string('orderNumber');
            $table->string('status');
            $table->double('grandTotal')->default(0);
            $table->timestamps();
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('storeId')->nullable();
            $table->bigInteger('warehouseId')->nullable();
            $table->string('poNumber');
            $table->date('orderDate');
            $table->string('status');
            $table->decimal('grandTotal', 15, 2)->default(0);
            $table->timestamps();
        });
    }

    public function test_it_filters_and_summarizes_orders_and_purchases_by_date_and_store(): void
    {
        DB::table('stores')->insert([
            ['id' => 1, 'name' => 'Central Store', 'isActive' => true, 'warehouseId' => 11],
            ['id' => 2, 'name' => 'Second Store', 'isActive' => true, 'warehouseId' => 22],
        ]);

        DB::table('orders')->insert([
            ['id' => 1, 'storeId' => 1, 'orderNumber' => 'ORD-1', 'status' => 'completed', 'grandTotal' => 100, 'created_at' => '2026-03-10 10:00:00', 'updated_at' => '2026-03-10 10:00:00'],
            ['id' => 2, 'storeId' => 1, 'orderNumber' => 'ORD-CANCELLED', 'status' => 'cancelled', 'grandTotal' => 500, 'created_at' => '2026-03-10 11:00:00', 'updated_at' => '2026-03-10 11:00:00'],
            ['id' => 3, 'storeId' => 2, 'orderNumber' => 'ORD-OTHER-STORE', 'status' => 'completed', 'grandTotal' => 70, 'created_at' => '2026-03-10 12:00:00', 'updated_at' => '2026-03-10 12:00:00'],
            ['id' => 4, 'storeId' => 1, 'orderNumber' => 'ORD-OTHER-DATE', 'status' => 'completed', 'grandTotal' => 40, 'created_at' => '2026-03-09 12:00:00', 'updated_at' => '2026-03-09 12:00:00'],
        ]);

        DB::table('purchase_orders')->insert([
            ['id' => 1, 'storeId' => null, 'warehouseId' => 11, 'poNumber' => 'PO-1', 'orderDate' => '2026-03-10', 'status' => 'received', 'grandTotal' => 30, 'created_at' => '2026-03-10 10:00:00', 'updated_at' => '2026-03-10 10:00:00'],
            ['id' => 2, 'storeId' => 1, 'warehouseId' => 11, 'poNumber' => 'PO-RETURNED', 'orderDate' => '2026-03-10', 'status' => 'returned', 'grandTotal' => 400, 'created_at' => '2026-03-10 11:00:00', 'updated_at' => '2026-03-10 11:00:00'],
            ['id' => 3, 'storeId' => 2, 'warehouseId' => 22, 'poNumber' => 'PO-OTHER-STORE', 'orderDate' => '2026-03-10', 'status' => 'received', 'grandTotal' => 20, 'created_at' => '2026-03-10 12:00:00', 'updated_at' => '2026-03-10 12:00:00'],
        ]);

        $this->withoutMiddleware();
        $response = $this->getJson('/api/income-expense-report?fromDate=2026-03-10&toDate=2026-03-10&storeId=1');

        $response
            ->assertOk()
            ->assertJsonPath('summary.totalIncome', 100)
            ->assertJsonPath('summary.totalExpense', 30)
            ->assertJsonPath('summary.netTotal', 70)
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['reference' => 'ORD-1'])
            ->assertJsonFragment(['reference' => 'PO-1', 'store' => 'Central Store']);
    }
}
