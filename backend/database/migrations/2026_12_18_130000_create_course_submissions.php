<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->foreignId('instructor_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('revision_number');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->json('snapshot');
            $table->char('snapshot_hash', 64);
            $table->timestamp('submitted_at');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->unique(['course_id', 'revision_number']);
            $table->index(['status', 'submitted_at']);
            $table->index(['instructor_id', 'course_id', 'submitted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_submissions');
    }
};
