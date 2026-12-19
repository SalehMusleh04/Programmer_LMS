<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->foreignId('canonical_course_id')->nullable()->after('instructor_id')->constrained('courses')->restrictOnDelete();
        });

        if (! Schema::hasTable('course_submissions')) {
            throw new RuntimeException('Course submissions must be migrated before course versions.');
        }

        Schema::create('course_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->restrictOnDelete();
            $table->foreignId('version_course_id')->unique()->constrained('courses')->restrictOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('status', 16)->default('draft');
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('parent_version_id')->nullable()->constrained('course_versions')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->unique(['course_id', 'version_number']);
            $table->index(['course_id', 'status', 'version_number']);
        });

        Schema::table('courses', function (Blueprint $table) {
            $table->foreignId('active_version_id')->nullable()->after('canonical_course_id')->constrained('course_versions')->restrictOnDelete();
        });

        foreach (['enrollments', 'payments', 'course_submissions'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignId('course_version_id')->nullable()->constrained('course_versions')->restrictOnDelete();
            });
        }

        $publishedCourses = DB::table('courses')
            ->whereNull('canonical_course_id')
            ->whereIn('status', ['published', 'archived'])
            ->orderBy('id')
            ->get(['id', 'instructor_id', 'updated_at']);

        foreach ($publishedCourses as $course) {
            $versionId = DB::table('course_versions')->insertGetId([
                'course_id' => $course->id,
                'version_course_id' => $course->id,
                'version_number' => 1,
                'status' => 'approved',
                'author_id' => $course->instructor_id,
                'activated_at' => $course->updated_at ?? now(),
                'created_at' => $course->updated_at ?? now(),
                'updated_at' => $course->updated_at ?? now(),
            ]);

            DB::table('courses')->where('id', $course->id)->update(['active_version_id' => $versionId]);
            DB::table('enrollments')->where('course_id', $course->id)->whereNull('course_version_id')->update(['course_version_id' => $versionId]);
            DB::table('payments')->where('course_id', $course->id)->whereNull('course_version_id')->update(['course_version_id' => $versionId]);
        }
    }

    public function down(): void
    {
        foreach (['payments', 'enrollments', 'course_submissions'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropForeign(['course_version_id']);
                $table->dropColumn('course_version_id');
            });
        }

        Schema::table('courses', function (Blueprint $table) {
            $table->dropForeign(['active_version_id']);
            $table->dropColumn('active_version_id');
            $table->dropForeign(['canonical_course_id']);
            $table->dropColumn('canonical_course_id');
        });

        Schema::dropIfExists('course_versions');
    }
};
