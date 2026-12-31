<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_campaigns', function (Blueprint $table) {
            $table->id();
            $table->text('message');
            $table->string('audience', 20);
            $table->foreignId('customer_group_id')->nullable()->constrained()->nullOnDelete();
            $table->json('customer_ids')->nullable();
            $table->dateTime('scheduled_at');
            $table->string('status', 20)->default('scheduled');
            $table->string('error', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'scheduled_at']);
        });

        Schema::create('sms_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sms_campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('phone', 20);
            $table->string('status', 20)->default('pending');
            $table->string('error', 500)->nullable();
            $table->dateTime('processed_at')->nullable();
            $table->unique(['sms_campaign_id', 'phone']); // nobody gets the same campaign twice
            $table->index(['sms_campaign_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_messages');
        Schema::dropIfExists('sms_campaigns');
    }
};
