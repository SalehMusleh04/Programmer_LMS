<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('course_resources', function (Blueprint $table) {
            $table->id();
            foreach (['course','section','lesson'] as $parent) {
                $table->foreignId($parent.'_id')->nullable($parent !== 'course')->constrained()->restrictOnDelete();
            }
            $table->string('title');
            $table->text('description')->nullable();
            $table->text('url')->nullable();
            $table->uuid('storage_key')->nullable()->unique();
            $table->string('filename')->nullable();
            $table->unsignedBigInteger('bytes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_resources');
    }
};
