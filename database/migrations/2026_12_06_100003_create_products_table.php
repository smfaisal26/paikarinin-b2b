<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('sku')->unique();
            $table->text('short_description')->nullable();
            $table->longText('description')->nullable();
            $table->string('unit', 30)->default('pcs');
            $table->decimal('base_price', 12, 2);          // base wholesale price
            $table->decimal('mrp', 12, 2)->nullable();     // retail price (shown to verified only)
            $table->unsignedInteger('moq')->default(1);    // minimum order quantity
            $table->unsignedInteger('order_step')->default(1); // qty must be a multiple of this
            $table->integer('stock_qty')->default(0);
            $table->boolean('track_stock')->default(true);
            $table->string('image')->nullable();
            $table->json('gallery')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->boolean('is_featured')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        // Fixed price per customer group (overrides the group's % discount).
        Schema::create('product_group_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_group_id')->constrained()->cascadeOnDelete();
            $table->decimal('price', 12, 2);
            $table->timestamps();
            $table->unique(['product_id', 'customer_group_id']);
        });

        // Quantity-based price breaks. customer_group_id NULL = applies to every group.
        Schema::create('product_price_tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_group_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('min_qty');
            $table->decimal('price', 12, 2);
            $table->timestamps();
            $table->unique(['product_id', 'customer_group_id', 'min_qty']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_price_tiers');
        Schema::dropIfExists('product_group_prices');
        Schema::dropIfExists('products');
    }
};
