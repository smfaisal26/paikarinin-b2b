<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('customer')->index()->after('id');
            $table->string('phone', 20)->nullable()->after('email');
            $table->string('business_name')->nullable()->after('phone');
            $table->text('address')->nullable()->after('business_name');
            $table->string('city')->nullable()->after('address');
            $table->foreignId('customer_group_id')->nullable()->after('city')
                ->constrained('customer_groups')->nullOnDelete();
            $table->boolean('is_active')->default(true)->after('customer_group_id');
            $table->timestamp('approved_at')->nullable()->after('is_active');
            $table->timestamp('last_login_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_group_id');
            $table->dropColumn(['role', 'phone', 'business_name', 'address', 'city', 'is_active', 'approved_at', 'last_login_at']);
        });
    }
};
