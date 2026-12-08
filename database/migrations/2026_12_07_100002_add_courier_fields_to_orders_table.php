<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('courier', 30)->nullable()->after('admin_note');
            $table->string('courier_consignment_id')->nullable()->index()->after('courier');
            $table->string('courier_tracking_code')->nullable()->after('courier_consignment_id');
            $table->string('courier_status', 50)->nullable()->after('courier_tracking_code');
            $table->decimal('courier_cod_amount', 12, 2)->nullable()->after('courier_status');
            $table->timestamp('courier_sent_at')->nullable()->after('courier_cod_amount');
            $table->timestamp('courier_updated_at')->nullable()->after('courier_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['courier', 'courier_consignment_id', 'courier_tracking_code', 'courier_status', 'courier_cod_amount', 'courier_sent_at', 'courier_updated_at']);
        });
    }
};
