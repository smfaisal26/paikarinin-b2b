<?php

use App\Support\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('kind', 20)->nullable()->unique()->after('id');
        });

        // is_active stays off so nothing that lists real categories can ever pick this row up.
        DB::table('categories')->insert([
            'kind' => 'latest', 'name' => 'নতুন পণ্য', 'slug' => 'new-products-section', 'sort_order' => 0,
            'is_active' => false, 'show_on_home' => (bool) Settings::get('home_latest_enabled', true),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('categories')->where('kind', 'latest')->delete();
        Schema::table('categories', function (Blueprint $table) {
            $table->dropUnique(['kind']);
            $table->dropColumn('kind');
        });
    }
};
