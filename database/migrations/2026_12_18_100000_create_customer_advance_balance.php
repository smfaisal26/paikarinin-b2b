<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Customer's money held by us (overpayments, cancelled-order payments). Cached; ledger is the source of truth.
            $table->decimal('advance_balance', 12, 2)->default(0)->after('credit_limit');
        });

        Schema::create('advance_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('amount', 12, 2); // + added to balance, - used / refunded
            $table->string('type', 20)->index(); // overpayment, applied, adjusted
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advance_transactions');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('advance_balance'));
    }
};
