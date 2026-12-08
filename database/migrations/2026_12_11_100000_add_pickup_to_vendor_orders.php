<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendor_orders', function (Blueprint $table) {
            $table->string('pickup_status', 20)->default('pending')->after('ready_at'); // pending, received
            $table->timestamp('received_at')->nullable()->after('pickup_status');
            $table->foreignId('received_by')->nullable()->after('received_at')->constrained('users')->nullOnDelete();
            $table->text('pickup_issue')->nullable()->after('received_by'); // short / damaged goods note
            $table->index('pickup_status');
        });

        // Existing staff keep full access: grant the new pickup permission.
        foreach (DB::table('users')->where('role', 'staff')->get(['id', 'permissions']) as $u) {
            $perms = json_decode((string) $u->permissions, true) ?: [];
            if (! in_array('vendors.pickup', $perms, true)) {
                $perms[] = 'vendors.pickup';
                DB::table('users')->where('id', $u->id)->update(['permissions' => json_encode($perms)]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('vendor_orders', function (Blueprint $table) {
            $table->dropIndex(['pickup_status']);
            $table->dropConstrainedForeignId('received_by');
            $table->dropColumn(['pickup_status', 'received_at', 'pickup_issue']);
        });
    }
};
