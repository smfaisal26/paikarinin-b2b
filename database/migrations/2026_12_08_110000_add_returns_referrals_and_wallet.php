<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('returned_at')->nullable()->after('cancelled_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('referred_by')->nullable()->after('customer_group_id')->constrained('users')->nullOnDelete();
            // Cached balance; wallet_transactions is the source of truth.
            $table->decimal('wallet_balance', 12, 2)->default(0)->after('points_balance');
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2); // + credit, - paid out / removed
            $table->string('type', 20)->index(); // referral, adjusted
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('source_user_id')->nullable()->constrained('users')->nullOnDelete(); // referred customer
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['order_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_transactions');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('referred_by');
            $table->dropColumn('wallet_balance');
        });
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('returned_at'));
    }
};
