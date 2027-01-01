<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Club commission: a share of every course sale collects in one fund. Once a month the
 * fund is split equally between club members (customers with enough direct paid referrals).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('club_distributions', function (Blueprint $table) {
            $table->id();
            $table->string('month', 7)->unique(); // 2027-01: one payout per calendar month
            $table->decimal('total', 12, 2);
            $table->decimal('share', 12, 2);
            $table->unsignedInteger('members_count');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Fund balance = sum(amount)
        Schema::create('club_fund_entries', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20); // sale, cancel, payout
            $table->decimal('amount', 12, 2);
            $table->foreignId('course_enrollment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('club_distribution_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['course_enrollment_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('club_fund_entries');
        Schema::dropIfExists('club_distributions');
    }
};
