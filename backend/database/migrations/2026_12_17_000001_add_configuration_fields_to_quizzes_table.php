<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->enum('difficulty', ['easy', 'medium', 'hard'])->default('medium');
            $table->unsignedInteger('questions_count')->default(10);
            $table->json('question_types')->nullable();
            $table->unsignedInteger('total_marks')->default(100);
            $table->unsignedInteger('duration_minutes')->default(30);
            $table->unsignedInteger('max_attempts')->default(1);
            $table->boolean('is_published')->default(false);
            $table->timestamp('available_from')->nullable();
            $table->timestamp('available_until')->nullable();
            $table->boolean('requires_review')->default(false);
            $table->string('programming_language')->nullable();
            $table->json('generation_blueprint')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropColumn([
                'difficulty', 'questions_count', 'question_types', 'total_marks',
                'duration_minutes', 'max_attempts', 'is_published', 'available_from',
                'available_until', 'requires_review', 'programming_language', 'generation_blueprint',
            ]);
        });
    }
};
