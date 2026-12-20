<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sections', function (Blueprint $table) {
            $table->foreignId('original_section_id')->nullable()->after('course_id')
                ->constrained('sections')->nullOnDelete();
        });

        Schema::table('lessons', function (Blueprint $table) {
            $table->foreignId('original_lesson_id')->nullable()->after('section_id')
                ->constrained('lessons')->nullOnDelete();
        });

        // Canonical curriculum rows have an unambiguous identity: their own IDs.
        // Existing revision copies are intentionally left unmapped because earlier
        // versions did not persist a source-to-copy relationship.
        if (Schema::hasColumn('courses', 'canonical_course_id')) {
            $canonicalCourses = DB::table('courses')->whereNull('canonical_course_id')->select('id');
            DB::table('sections')->whereIn('course_id', $canonicalCourses)
                ->update(['original_section_id' => DB::raw('id')]);

            $canonicalSections = DB::table('sections')->whereNotNull('original_section_id')->select('id');
            DB::table('lessons')->whereIn('section_id', $canonicalSections)
                ->update(['original_lesson_id' => DB::raw('id')]);
        }
    }

    public function down(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->dropConstrainedForeignId('original_lesson_id');
        });
        Schema::table('sections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('original_section_id');
        });
    }
};
