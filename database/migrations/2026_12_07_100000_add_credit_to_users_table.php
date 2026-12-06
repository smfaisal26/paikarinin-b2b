<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Max outstanding due allowed for "বাকিতে" (credit) orders. 0 = no credit.
            $table->decimal('credit_limit', 12, 2)->default(0)->after('customer_group_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('credit_limit'));
    }
};
