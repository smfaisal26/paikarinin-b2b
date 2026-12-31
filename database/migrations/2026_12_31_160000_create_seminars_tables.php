<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seminars', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->dateTime('starts_at')->index();
            $table->string('meet_url');
            $table->timestamps();
        });

        Schema::create('seminar_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seminar_id')->constrained()->cascadeOnDelete();
            $table->foreignId('seminar_guest_id')->constrained()->cascadeOnDelete();
            $table->dateTime('joined_at');
            $table->unique(['seminar_id', 'seminar_guest_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seminar_attendances');
        Schema::dropIfExists('seminars');
    }
};
