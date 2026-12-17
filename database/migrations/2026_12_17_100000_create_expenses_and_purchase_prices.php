<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Our buying cost per unit (admin only, never shown to customers).
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('purchase_price', 12, 2)->nullable()->after('base_price');
        });
        Schema::table('product_variants', function (Blueprint $table) {
            $table->decimal('purchase_price', 12, 2)->nullable()->after('price');
        });
        // Cost per unit frozen when the order is placed, so later price changes don't rewrite old profit.
        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('unit_cost', 12, 2)->nullable()->after('unit_price');
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->date('expense_date')->index();
            $table->string('category', 100)->index();
            $table->string('title');
            $table->decimal('amount', 12, 2);
            $table->string('payment_method', 30)->nullable();
            $table->text('note')->nullable();
            $table->string('receipt')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn('unit_cost'));
        Schema::table('product_variants', fn (Blueprint $t) => $t->dropColumn('purchase_price'));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('purchase_price'));
    }
};
