<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->unsignedInteger('attempt_number')->default(1);
            $table->enum('status', [
                'generating', 'in_progress', 'submitted', 'grading',
                'pending_review', 'completed', 'expired', 'failed',
            ])->default('generating');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->json('config_snapshot')->nullable();
            $table->decimal('earned_marks', 8, 2)->default(0);
            $table->text('instructor_feedback')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('published_at')->nullable();
        });

        // Number any existing attempts before enforcing uniqueness. Legacy scores are out of 100.
        $previous = null;
        $number = 0;
        $attempts = DB::table('quiz_attempts')->orderBy('user_id')->orderBy('quiz_id')->orderBy('id');
        foreach ($attempts->lazy() as $attempt) {
            $pair = [$attempt->user_id, $attempt->quiz_id];
            $number = $pair === $previous ? $number + 1 : 1;
            $previous = $pair;

            DB::table('quiz_attempts')->where('id', $attempt->id)->update([
                'attempt_number' => $number,
                'status' => $attempt->submitted_at ? 'completed' : 'in_progress',
                'earned_marks' => $attempt->score,
                'started_at' => $attempt->created_at,
            ]);
        }

        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->unique(['user_id', 'quiz_id', 'attempt_number']);
        });
    }

    public function down(): void
    {
        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'quiz_id', 'attempt_number']);
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn([
                'attempt_number', 'status', 'started_at', 'expires_at', 'config_snapshot',
                'earned_marks', 'instructor_feedback', 'reviewed_at', 'published_at',
            ]);
        });
    }
};
