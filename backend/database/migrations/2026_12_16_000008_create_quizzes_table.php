<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quizzes', function (Blueprint $table) {
            $table->id();
            $table->morphs('quizzable'); // quizzable_type (lesson / section / course) + quizzable_id, indexed
            $table->string('title');
            $table->boolean('is_ai_generated')->default(false);
            $table->unsignedTinyInteger('pass_score')->default(60); // 0-100
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quizzes');
    }
};
