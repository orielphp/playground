<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SQLite does not index a foreign key by itself. The timesheets list (5000 seeded rows) sorts on its
 * date and filters on employee and project, every expense line save sums the lines by expense, and
 * an order's payments and a product's categories are read by their key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hr_timesheets', function (Blueprint $table): void {
            $table->index('employee_id');
            $table->index('project_id');
            $table->index('date');
        });
        Schema::table('hr_expense_lines', fn (Blueprint $table) => $table->index('expense_id'));
        Schema::table('shop_payments', fn (Blueprint $table) => $table->index('order_id'));
        Schema::table('shop_product_category_product', function (Blueprint $table): void {
            $table->index('product_id');
            $table->index('product_category_id');
        });
    }

    public function down(): void
    {
        Schema::table('hr_timesheets', function (Blueprint $table): void {
            $table->dropIndex(['employee_id']);
            $table->dropIndex(['project_id']);
            $table->dropIndex(['date']);
        });
        Schema::table('hr_expense_lines', fn (Blueprint $table) => $table->dropIndex(['expense_id']));
        Schema::table('shop_payments', fn (Blueprint $table) => $table->dropIndex(['order_id']));
        Schema::table('shop_product_category_product', function (Blueprint $table): void {
            $table->dropIndex(['product_id']);
            $table->dropIndex(['product_category_id']);
        });
    }
};
