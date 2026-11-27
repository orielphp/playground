<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SQLite does not index a foreign key by itself, so the Shop dashboard's count of each customer's
 * orders and each order's items read the whole child table once per parent row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_orders', fn (Blueprint $table) => $table->index('customer_id'));
        Schema::table('shop_order_items', fn (Blueprint $table) => $table->index('order_id'));
    }

    public function down(): void
    {
        Schema::table('shop_orders', fn (Blueprint $table) => $table->dropIndex(['customer_id']));
        Schema::table('shop_order_items', fn (Blueprint $table) => $table->dropIndex(['order_id']));
    }
};
