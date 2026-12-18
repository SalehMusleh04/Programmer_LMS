<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('student_project_submissions', function (Blueprint $table) {
            $table->unsignedTinyInteger('grade')->nullable();
            $table->text('feedback')->nullable();
            $table->timestamp('reviewed_at')->nullable();
        });
    }
    public function down(): void
    {
        Schema::table('student_project_submissions', fn (Blueprint $table) => $table->dropColumn(['grade', 'feedback', 'reviewed_at']));
    }
};
