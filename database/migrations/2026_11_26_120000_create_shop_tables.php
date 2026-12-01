<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Shop of the Filament demo, column for column, under a `shop_` prefix. Departures from the demo:
 * product images are a json list of public disk paths, categories carry a colour, countries are
 * uppercase alpha-2, currencies uppercase ISO 4217, payments gain `paid_at` and a wider amount, and
 * every relation has a foreign key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_brands', function (Blueprint $table) {
            $table->id();
            // NOCASE on names and titles: the demo's MySQL sorts them ignoring case, SQLite compares bytes.
            $table->string('name')->collation('NOCASE');
            $table->string('slug')->unique();
            $table->string('website')->nullable();
            $table->longText('description')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('is_visible')->default(false);
            $table->string('seo_title', 60)->nullable();
            $table->string('seo_description', 160)->nullable();
            $table->integer('sort')->nullable();
            $table->timestamps();
        });

        Schema::create('shop_product_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('shop_product_categories')->cascadeOnDelete();
            $table->string('name')->collation('NOCASE');
            $table->string('slug')->unique();
            $table->longText('description')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('is_visible')->default(false);
            $table->string('color', 7)->nullable();
            $table->string('seo_title', 60)->nullable();
            $table->string('seo_description', 160)->nullable();
            $table->timestamps();
        });

        Schema::create('shop_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->nullable()->constrained('shop_brands')->nullOnDelete();
            $table->string('name')->collation('NOCASE');
            $table->string('slug')->unique()->nullable();
            $table->string('sku')->unique()->nullable();
            $table->string('barcode')->unique()->nullable();
            $table->longText('description')->nullable();
            $table->unsignedBigInteger('qty')->default(0);
            $table->unsignedBigInteger('security_stock')->default(0);
            $table->boolean('featured')->default(false);
            $table->boolean('is_visible')->default(false);
            $table->decimal('old_price', 10, 2)->nullable();
            $table->decimal('price', 10, 2)->nullable();
            $table->decimal('cost', 10, 2)->nullable();
            $table->enum('type', ['deliverable', 'downloadable'])->nullable();
            $table->boolean('backorder')->default(false);
            $table->boolean('requires_shipping')->default(false);
            $table->date('published_at')->nullable();
            $table->string('seo_title', 60)->nullable();
            $table->string('seo_description', 160)->nullable();
            foreach (['weight' => 'kg', 'height' => 'cm', 'width' => 'cm', 'depth' => 'cm', 'volume' => 'l'] as $dimension => $unit) {
                $table->decimal("{$dimension}_value", 10, 2)->unsigned()->nullable()->default(0);
                $table->string("{$dimension}_unit")->default($unit);
            }
            $table->json('images')->nullable();
            $table->timestamps();
        });

        Schema::create('shop_product_category_product', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_category_id')->constrained('shop_product_categories')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('shop_products')->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('shop_customers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->collation('NOCASE');
            $table->string('email')->unique();
            $table->string('photo')->nullable();
            $table->string('phone')->nullable();
            $table->date('birthday')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('shop_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->nullable()->constrained('shop_customers')->nullOnDelete();
            $table->string('number', 32)->unique();
            $table->decimal('total_price', 12, 2)->nullable();
            $table->enum('status', ['new', 'processing', 'shipped', 'delivered', 'cancelled'])->default('new');
            $table->decimal('shipping_price')->nullable();
            $table->string('shipping_method')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('shop_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('shop_orders')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('shop_products')->cascadeOnDelete();
            $table->integer('qty');
            $table->decimal('unit_price', 10, 2);
            $table->integer('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('shop_order_addresses', function (Blueprint $table) {
            $table->id();
            $table->morphs('addressable');
            $table->char('country', 2)->nullable();
            $table->string('street')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('zip')->nullable();
            $table->timestamps();
        });

        Schema::create('shop_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('shop_orders')->cascadeOnDelete();
            $table->string('reference');
            $table->string('provider');
            $table->string('method');
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3);
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('shop_addresses', function (Blueprint $table) {
            $table->id();
            $table->char('country', 2)->nullable();
            $table->string('street')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('zip')->nullable();
            match (Schema::getConnection()->getDriverName()) {
                // Postgres before 18 has no virtual generated columns.
                'pgsql' => $table->string('full_address')->storedAs("street || ', ' || zip || ' ' || city"),
                'mysql', 'mariadb' => $table->string('full_address')->virtualAs("CONCAT(street, ', ', zip, ' ', city)"),
                default => $table->string('full_address')->virtualAs("street || ', ' || zip || ' ' || city"),
            };
            $table->timestamps();
        });

        Schema::create('shop_addressables', function (Blueprint $table) {
            $table->foreignId('address_id')->constrained('shop_addresses')->cascadeOnDelete();
            $table->morphs('addressable');
        });

        // Shared with the later Blog stage, so unprefixed, as the blueprint plans.
        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->nullable()->constrained('shop_customers')->cascadeOnDelete();
            $table->morphs('commentable');
            $table->text('title')->nullable();
            $table->text('content')->nullable();
            $table->boolean('is_visible')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['comments', 'shop_addressables', 'shop_addresses', 'shop_payments', 'shop_order_addresses', 'shop_order_items', 'shop_orders', 'shop_customers', 'shop_product_category_product', 'shop_products', 'shop_product_categories', 'shop_brands'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
