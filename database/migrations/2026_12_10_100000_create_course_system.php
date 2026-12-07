<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Learning system: courses split into days, YouTube lessons, quizzes, assignments,
 * files, notices, paid enrollments (manual bKash/Nagad approval) and certificates.
 * An approved enrollment makes the customer a "partner" (3-level referral earnings).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('partner_since')->nullable()->after('referred_by');
        });

        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('short_description')->nullable();
            $table->longText('description')->nullable();
            $table->string('image')->nullable();
            $table->decimal('fee', 12, 2)->default(0);
            $table->unsignedInteger('duration_days')->nullable(); // access period after approval; null = lifetime
            $table->boolean('makes_partner')->default(true);
            $table->boolean('certificate_enabled')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('course_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('day_number');
            $table->string('title');
            $table->text('description')->nullable();
            $table->boolean('quiz_required')->default(false); // must pass quiz to unlock next day
            $table->unsignedTinyInteger('quiz_pass_percent')->default(60);
            $table->string('assignment_title')->nullable();
            $table->text('assignment_instructions')->nullable();
            $table->timestamps();
            $table->unique(['course_id', 'day_number']);
        });

        Schema::create('course_lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_day_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('youtube_id', 20);
            $table->unsignedInteger('duration_seconds')->nullable(); // learnt from the player
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('course_quiz_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_day_id')->constrained()->cascadeOnDelete();
            $table->text('question');
            $table->json('options');
            $table->unsignedTinyInteger('correct_option'); // 0-based index into options
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('course_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_day_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('path');
            $table->timestamps();
        });

        Schema::create('course_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->nullable()->constrained()->cascadeOnDelete(); // null = all students
            $table->string('title');
            $table->text('body')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('course_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->decimal('fee', 12, 2)->default(0); // snapshot
            $table->string('payment_method', 20)->nullable();
            $table->string('sender_number', 30)->nullable();
            $table->string('trx_id', 60)->nullable();
            $table->string('status', 20)->default('pending')->index(); // pending, active, rejected, cancelled
            $table->text('admin_note')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedInteger('unlocked_day')->default(0); // admin can open days up to this number
            $table->timestamp('completed_at')->nullable();
            $table->string('certificate_code', 20)->nullable()->unique();
            $table->timestamp('certificate_issued_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'course_id']);
        });

        Schema::create('course_lesson_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_enrollment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_lesson_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('watched_seconds')->default(0); // distinct seconds watched
            $table->json('watched_ranges')->nullable(); // [[start, end], ...] seconds, merged
            $table->unsignedTinyInteger('percent')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['course_enrollment_id', 'course_lesson_id'], 'lesson_progress_unique');
        });

        Schema::create('course_quiz_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_enrollment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_day_id')->constrained()->cascadeOnDelete();
            $table->json('answers');
            $table->unsignedInteger('score');
            $table->unsignedInteger('total');
            $table->unsignedTinyInteger('percent');
            $table->boolean('passed')->default(false);
            $table->timestamps();
        });

        Schema::create('course_assignment_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_enrollment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_day_id')->constrained()->cascadeOnDelete();
            $table->text('body')->nullable();
            $table->string('file')->nullable();
            $table->string('status', 20)->default('submitted')->index(); // submitted, reviewed
            $table->unsignedInteger('marks')->nullable();
            $table->text('feedback')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        Schema::table('wallet_transactions', function (Blueprint $table) {
            $table->foreignId('course_enrollment_id')->nullable()->after('order_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('wallet_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('course_enrollment_id');
        });
        Schema::dropIfExists('course_assignment_submissions');
        Schema::dropIfExists('course_quiz_attempts');
        Schema::dropIfExists('course_lesson_progress');
        Schema::dropIfExists('course_enrollments');
        Schema::dropIfExists('course_notices');
        Schema::dropIfExists('course_files');
        Schema::dropIfExists('course_quiz_questions');
        Schema::dropIfExists('course_lessons');
        Schema::dropIfExists('course_days');
        Schema::dropIfExists('courses');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('partner_since');
        });
    }
};
