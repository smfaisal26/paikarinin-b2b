<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('contact_name')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->text('pickup_address')->nullable();
            $table->text('payout_details')->nullable();
            $table->decimal('commission_percent', 5, 2)->nullable(); // null = settings default
            $table->string('status', 20)->default('active');        // active, inactive, suspended
            $table->decimal('balance', 12, 2)->default(0);           // payable to vendor
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('vendor_id')->nullable()->after('role')->constrained()->nullOnDelete();
            $table->json('permissions')->nullable()->after('vendor_id');
        });
        // Existing staff keep everything they could do before.
        DB::table('users')->where('role', 'staff')->update(['permissions' => json_encode(Permissions::keys())]);

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('vendor_id')->nullable()->after('category_id')->constrained()->nullOnDelete();
            $table->string('approval_status', 20)->default('approved')->after('is_featured')->index();
            $table->text('rejection_reason')->nullable()->after('approval_status');
            $table->timestamp('approved_at')->nullable()->after('rejection_reason');
            $table->foreignId('approved_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('sku', 100)->nullable();
            $table->decimal('price', 12, 2)->nullable(); // null = product price
            $table->integer('stock_qty')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('variant_id')->nullable()->after('product_id')->constrained('product_variants')->nullOnDelete();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('variant_id')->nullable()->after('product_id')->constrained('product_variants')->nullOnDelete();
            $table->string('variant_name')->nullable()->after('product_name');
            $table->foreignId('vendor_id')->nullable()->after('variant_id')->constrained()->nullOnDelete();
            $table->decimal('commission_percent', 5, 2)->nullable()->after('line_total');
        });

        Schema::create('vendor_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('new'); // new, processing, ready
            $table->text('packing_note')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'vendor_id']);
        });

        Schema::create('vendor_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // sale, return, payout, adjustment
            $table->decimal('amount', 12, 2); // + increases payable, - decreases
            $table->decimal('gross', 12, 2)->nullable();
            $table->decimal('commission', 12, 2)->nullable();
            $table->decimal('balance_after', 12, 2);
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['vendor_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_transactions');
        Schema::dropIfExists('vendor_orders');
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('variant_id');
            $table->dropConstrainedForeignId('vendor_id');
            $table->dropColumn(['variant_name', 'commission_percent']);
        });
        Schema::table('stock_movements', fn (Blueprint $table) => $table->dropConstrainedForeignId('variant_id'));
        Schema::dropIfExists('product_variants');
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vendor_id');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['approval_status', 'rejection_reason', 'approved_at']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vendor_id');
            $table->dropColumn('permissions');
        });
        Schema::dropIfExists('vendors');
    }
};
