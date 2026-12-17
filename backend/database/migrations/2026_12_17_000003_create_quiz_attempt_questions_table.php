<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quiz_attempt_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attempt_id')->constrained('quiz_attempts')->cascadeOnDelete();
            $table->string('type');
            $table->longText('question_text');
            $table->json('options')->nullable();
            $table->json('correct_answer')->nullable();
            $table->text('explanation')->nullable();
            $table->longText('starter_code')->nullable();
            $table->json('test_cases')->nullable();
            $table->json('student_answer')->nullable();
            $table->decimal('marks', 8, 2);
            $table->decimal('auto_marks', 8, 2)->nullable();
            $table->decimal('override_marks', 8, 2)->nullable();
            $table->json('grading_results')->nullable();
            $table->text('instructor_feedback')->nullable();
            $table->unsignedInteger('order');
            $table->timestamps();

            $table->unique(['attempt_id', 'order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_attempt_questions');
    }
};
