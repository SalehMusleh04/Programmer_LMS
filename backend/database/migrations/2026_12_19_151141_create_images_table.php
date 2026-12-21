<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('images', function (Blueprint $table) {
            $table->id();
            $table->morphs('imageable');
            $table->string('role', 40);
            // A nullable generated key enforces one thumbnail/avatar per owner
            // while allowing an unlimited number of gallery images.
            $table->string('singleton_role', 40)->nullable()->storedAs("CASE WHEN role IN ('thumbnail', 'avatar') THEN role ELSE NULL END");
            $table->string('disk', 40)->default('public');
            $table->string('path');
            $table->string('original_name')->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('alt_text')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['imageable_type', 'imageable_id', 'singleton_role'], 'images_singleton_role_unique');
            $table->index(['imageable_type', 'imageable_id', 'role', 'sort_order'], 'images_owner_role_order_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('images');
    }
};
