<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseSubmission;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Payment;
use App\Models\Section;
use App\Models\User;
use App\Services\Instructor\CourseReadinessService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class InstructorDashboardDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Instructor dashboard demo data can only be seeded locally or in tests.');
        }

        if (! Schema::hasTable('course_submissions')) {
            throw new RuntimeException('Run the course submissions migration before seeding dashboard demo data.');
        }

        $instructor = User::query()->where('email', 'instructor001@demo.lms.test')
            ->where('role', 'instructor')->where('status', 'active')->first();
        if (! $instructor) {
            throw new RuntimeException('Create the demo accounts first with: php artisan db:seed --class=DemoAccountsSeeder');
        }

        $students = collect(range(1, 12))->mapWithKeys(function (int $number): array {
            $email = sprintf('student%03d@demo.lms.test', $number);
            $student = User::query()->where('email', $email)->where('role', 'student')->where('status', 'active')->first();
            if (! $student) {
                throw new RuntimeException('The demo student accounts are missing. Seed DemoAccountsSeeder first.');
            }

            return [$number => $student];
        });

        DB::transaction(function () use ($instructor, $students): void {
            $specs = [
                ['key' => 'laravel', 'category' => 'Backend Development', 'slug' => 'demo-backend-development', 'title' => 'DEMO · Laravel API Foundations', 'price' => '49.00', 'level' => 'intermediate', 'status' => 'published', 'video' => 'https://www.youtube.com/watch?v=rfscVS0vtbw'],
                ['key' => 'react', 'category' => 'Frontend Development', 'slug' => 'demo-frontend-development', 'title' => 'DEMO · React Dashboard Studio', 'price' => '79.00', 'level' => 'intermediate', 'status' => 'published', 'video' => 'https://www.youtube.com/watch?v=SqcY0GlETPk'],
                ['key' => 'python', 'category' => 'Python Programming', 'slug' => 'demo-python-programming', 'title' => 'DEMO · Python Automation Lab', 'price' => '39.50', 'level' => 'beginner', 'status' => 'published', 'video' => 'https://www.youtube.com/watch?v=kqtD5dpn9C8'],
                ['key' => 'approval', 'category' => 'Backend Development', 'slug' => 'demo-backend-development', 'title' => 'DEMO · Approval Workflow Practice', 'price' => '0.00', 'level' => 'beginner', 'status' => 'draft', 'video' => 'https://www.youtube.com/watch?v=rfscVS0vtbw'],
            ];

            $courses = [];
            foreach ($specs as $spec) {
                $category = Category::query()->firstOrCreate(
                    ['slug' => $spec['slug']],
                    ['name' => $spec['category']]
                );
                $course = Course::query()->firstOrCreate(
                    ['instructor_id' => $instructor->id, 'title' => $spec['title']],
                    [
                        'category_id' => $category->id,
                        'description' => 'DEMO DATA — sample course used to preview the Instructor Dashboard. No real purchase or learner activity is represented.',
                        'thumbnail' => 'https://placehold.co/1200x675/35108f/ffffff?text=DEMO+Course',
                        'price' => $spec['price'],
                        'level' => $spec['level'],
                        'status' => $spec['status'],
                    ]
                );
                $courses[$spec['key']] = $course;

                $section = Section::query()->firstOrCreate(
                    ['course_id' => $course->id, 'title' => 'DEMO · Getting Started'],
                    ['order' => 1]
                );
                Lesson::query()->firstOrCreate(
                    ['section_id' => $section->id, 'title' => 'DEMO · Course Introduction'],
                    [
                        'type' => 'video',
                        'video_url' => $spec['video'],
                        'content' => null,
                        'duration' => 12,
                        'order' => 1,
                    ]
                );

                if (DB::table('coding_projects')->where('course_id', $course->id)->where('title', 'DEMO · Build a Mini Project')->doesntExist()) {
                    DB::table('coding_projects')->insert([
                        'course_id' => $course->id,
                        'section_id' => $section->id,
                        'title' => 'DEMO · Build a Mini Project',
                        'description' => 'Sample project for previewing the Instructor workspace.',
                        'instructions' => 'Create a small application that demonstrates the concepts in this demo course.',
                        'requirements' => 'Use readable code and include a short README.',
                        'deliverables' => 'Source code and README file.',
                        'difficulty' => $spec['level'],
                        'estimated_minutes' => 60,
                        'reference_urls' => json_encode([], JSON_THROW_ON_ERROR),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                if (DB::table('course_resources')->where('course_id', $course->id)->where('title', 'DEMO · Reference Notes')->doesntExist()) {
                    DB::table('course_resources')->insert([
                        'course_id' => $course->id,
                        'section_id' => $section->id,
                        'title' => 'DEMO · Reference Notes',
                        'description' => 'Sample external resource for previewing course resources.',
                        'url' => 'https://laravel.com/docs',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            $sales = [
                ['course' => 'laravel', 'student' => 1, 'status' => 'paid', 'amount' => '49.00', 'currency' => 'usd', 'days_ago' => 3],
                ['course' => 'laravel', 'student' => 2, 'status' => 'paid', 'amount' => '49.00', 'currency' => 'usd', 'days_ago' => 8],
                ['course' => 'laravel', 'student' => 3, 'status' => 'pending', 'amount' => '49.00', 'currency' => 'usd', 'days_ago' => 1],
                ['course' => 'laravel', 'student' => 4, 'status' => 'failed', 'amount' => '49.00', 'currency' => 'usd', 'days_ago' => 2],
                ['course' => 'react', 'student' => 5, 'status' => 'paid', 'amount' => '79.00', 'currency' => 'usd', 'days_ago' => 2],
                ['course' => 'react', 'student' => 6, 'status' => 'paid', 'amount' => '79.00', 'currency' => 'usd', 'days_ago' => 9],
                ['course' => 'react', 'student' => 7, 'status' => 'paid', 'amount' => '79.00', 'currency' => 'usd', 'days_ago' => 14],
                ['course' => 'python', 'student' => 8, 'status' => 'paid', 'amount' => '39.50', 'currency' => 'eur', 'days_ago' => 17],
            ];

            foreach ($sales as $sale) {
                $course = $courses[$sale['course']];
                $student = $students[$sale['student']];
                $paidAt = now()->subDays($sale['days_ago'])->setTime(12, 0);
                $sessionId = sprintf('demo-seed-%s-%s-%s', $sale['course'], $sale['student'], $sale['status']);
                $payment = Payment::query()->firstOrCreate(
                    ['stripe_session_id' => $sessionId],
                    [
                        'user_id' => $student->id,
                        'course_id' => $course->id,
                        'amount' => $sale['amount'],
                        'currency' => $sale['currency'],
                        'status' => $sale['status'],
                    ]
                );
                if ($payment->wasRecentlyCreated) {
                    $payment->forceFill(['created_at' => $paidAt, 'updated_at' => $paidAt])->save();
                }

                if ($sale['status'] === 'paid') {
                    Enrollment::query()->firstOrCreate(
                        ['user_id' => $student->id, 'course_id' => $course->id],
                        ['progress_percent' => 20 + (($sale['student'] % 4) * 15), 'enrolled_at' => $paidAt]
                    );
                }
            }

            foreach (['laravel' => [9, 10], 'react' => [11, 12], 'python' => [1, 8]] as $courseKey => $reviewers) {
                foreach ($reviewers as $studentNumber) {
                    $courses[$courseKey]->reviews()->firstOrCreate(
                        ['user_id' => $students[$studentNumber]->id],
                        ['rating' => $studentNumber % 2 ? 5 : 4, 'comment' => 'DEMO DATA — sample course review.']
                    );
                }
            }

            $approvalCourse = $courses['approval'];
            if (! $approvalCourse->submissions()->exists()) {
                $readiness = app(CourseReadinessService::class);
                if (! $readiness->evaluate($approvalCourse)['ready']) {
                    throw new RuntimeException('The demo approval course is not ready for submission.');
                }
                $snapshot = $readiness->snapshot($approvalCourse);
                $encoded = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                CourseSubmission::query()->create([
                    'course_id' => $approvalCourse->id,
                    'instructor_id' => $instructor->id,
                    'revision_number' => 1,
                    'status' => 'pending',
                    'snapshot' => $snapshot,
                    'snapshot_hash' => hash('sha256', $encoded),
                    'submitted_at' => now()->subHours(4),
                ]);
            }
        });

        $this->command?->info('Instructor dashboard demo data is ready. Demo paid sales are marked with demo-seed session IDs and DEMO course titles.');
    }
}
