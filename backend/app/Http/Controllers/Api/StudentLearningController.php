<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\HomeController;
use App\Http\Resources\PublicCourseResource;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Section;
use App\Services\Instructor\CourseRevisionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudentLearningController extends Controller
{
    private function enrollment(Request $request, Course $course): Enrollment
    {
        abort_unless(
            $request->user()?->isStudent() && $request->user()->status === 'active',
            403,
        );
        abort_unless(in_array($course->status, ['published', 'archived'], true), 404);

        return Enrollment::where('user_id', $request->user()->id)
            ->where('course_id', $course->id)
            ->with('courseVersion.versionCourse')
            ->firstOrFail();
    }

    private function versionCourse(Course $course, ?Enrollment $enrollment = null): Course
    {
        $version = $enrollment?->courseVersion;
        if ($version) {
            abort_unless((int) $version->course_id === (int) $course->id && $version->status === 'approved', 404);
            $versionCourse = $version->versionCourse;
            abort_unless($versionCourse && (! $versionCourse->canonical_course_id
                || (int) $versionCourse->canonical_course_id === (int) $course->id), 404);
            return $versionCourse;
        }

        $active = $course->activeVersion;
        if ($active) {
            abort_unless($active->status === 'approved', 404);
            return $active->versionCourse ?? $course;
        }

        return $course;
    }

    public function details(Course $course)
    {
        abort_unless($course->status === 'published', 404);

        $versionCourse = $this->versionCourse($course);
        $versionCourse->load([
            'instructor:id,name,avatar',
            'category:id,name',
            'sections.lessons:id,section_id,title,type,duration,order',
        ]);
        $versionCourse->setAttribute('id', $course->id);
        $versionCourse->setAttribute('status', $course->status);

        return response()->json((new PublicCourseResource($versionCourse))->resolve());
    }

    public function index(Request $request)
    {
        return Enrollment::where('user_id', $request->user()->id)
            ->with([
                'course.instructor:id,name',
                'course.category:id,name',
                'courseVersion.versionCourse.instructor:id,name',
                'courseVersion.versionCourse.category:id,name',
            ])
            ->latest()
            ->get()
            ->each(function (Enrollment $enrollment): void {
                if ($enrollment->courseVersion?->versionCourse) {
                    $versionCourse = $enrollment->courseVersion->versionCourse;
                    $versionCourse->setAttribute('id', $enrollment->course_id);
                    $versionCourse->setAttribute('thumbnail', HomeController::fileUrl($versionCourse->thumbnail));
                    $enrollment->setRelation('course', $versionCourse);
                    $enrollment->unsetRelation('courseVersion');
                }
            });
    }

    public function analytics(Request $request)
    {
        $enrollments = Enrollment::where('user_id', $request->user()->id)->get();
        $total = $enrollments->count();

        return response()->json([
            'enrolled_courses' => $total,
            'completed_courses' => $enrollments->whereNotNull('completed_at')->count(),
            'in_progress_courses' => $enrollments->whereNull('completed_at')->count(),
            'average_progress' => $total ? (int) round($enrollments->avg('progress_percent')) : 0,
            'completed_lessons' => LessonProgress::where('user_id', $request->user()->id)
                ->where('is_completed', true)
                ->whereHas('lesson.section', fn ($query) => $query->whereIn('course_id', $enrollments->pluck('course_id')))
                ->count(),
        ]);
    }

    private function quizzes(Course $course)
    {
        $revisions = app(CourseRevisionService::class);
        $courseIds = $revisions->quizTargetIdsInWorkspace('course', $course);
        $sectionIds = $revisions->quizTargetIdsInWorkspace('section', $course);
        $lessonIds = $revisions->quizTargetIdsInWorkspace('lesson', $course);

        // The traditional player only handles fixed questions, never personalized quizzes.
        return Quiz::where('is_ai_generated', false)
            // Old fixed quizzes predate publication controls; retain those legacy rows.
            ->where(fn ($published) => $published->where('is_published', true)->orWhereNull('question_types'))
            ->where(function ($query) use ($courseIds, $sectionIds, $lessonIds) {
            $query
                ->where(function ($question) use ($courseIds) {
                    $question
                        ->where('quizzable_type', (new Course)->getMorphClass())
                        ->whereIn('quizzable_id', $courseIds);
                })
                ->orWhere(function ($question) use ($sectionIds) {
                    $question
                        ->where('quizzable_type', (new Section)->getMorphClass())
                        ->whereIn('quizzable_id', $sectionIds);
                })
                ->orWhere(function ($question) use ($lessonIds) {
                    $question
                        ->where('quizzable_type', (new Lesson)->getMorphClass())
                        ->whereIn('quizzable_id', $lessonIds);
                });
        })
            ->orderBy('id')
            ->get();
    }

    public function player(Request $request, Course $course)
    {
        $enrollment = $this->enrollment($request, $course);
        $versionCourse = $this->versionCourse($course, $enrollment);
        $versionCourse->load(['sections.lessons', 'category:id,name', 'instructor:id,name,avatar']);
        $course->load('codingProjects');

        $completed = LessonProgress::where('user_id', $request->user()->id)
            ->where('is_completed', true)
            ->whereIn('lesson_id', $versionCourse->lessons()->pluck('lessons.id'))
            ->pluck('lesson_id');

        $quizzes = $this->quizzes($versionCourse);

        $passed = QuizAttempt::where('user_id', $request->user()->id)
            ->where('passed', true)
            ->whereIn('quiz_id', $quizzes->pluck('id'))
            ->pluck('quiz_id')
            ->unique();

        $preliminary = $quizzes->where(
            'quizzable_type',
            '!=',
            (new Course)->getMorphClass(),
        );

        $unlocked = $preliminary->count() >= 3
            && $preliminary
                ->filter(fn ($quiz) => $passed->contains($quiz->id))
                ->count() >= 3;

        $courseData = $versionCourse->toArray();
        $courseData['id'] = $course->id;
        $courseData['status'] = $course->status;
        unset($courseData['active_version_id']);

        return response()->json([
            'course' => $courseData,
            'progress_percent' => $enrollment->progress_percent,
            'completed_lessons' => $completed,
            'project_submissions' => DB::table('student_project_submissions')->where('user_id', $request->user()->id)->whereIn('project_id', $course->codingProjects->pluck('id'))->get(['project_id', 'submission_url', 'grade', 'feedback', 'reviewed_at', 'updated_at']),
            'quizzes' => $quizzes
                ->map(fn ($quiz) => [
                    'id' => $quiz->id,
                    'title' => $quiz->title,
                    'quizzable_type' => $quiz->quizzable_type,
                    'quizzable_id' => $quiz->quizzable_id,
                    'is_final' => $quiz->quizzable_type === (new Course)->getMorphClass(),
                    'locked' => $quiz->quizzable_type === (new Course)->getMorphClass()
                        && ! $unlocked,
                    'passed' => $passed->contains($quiz->id),
                ])
                ->values(),
        ]);
    }

    public function complete(Request $request, Course $course, Lesson $lesson)
    {
        $enrollment = $this->enrollment($request, $course);
        $versionCourse = $this->versionCourse($course, $enrollment);
        abort_unless($lesson->section->course_id === $versionCourse->id, 404);

        return DB::transaction(function () use (
            $request,
            $versionCourse,
            $lesson,
            $enrollment,
        ) {
            LessonProgress::updateOrCreate(
                [
                    'user_id' => $request->user()->id,
                    'lesson_id' => $lesson->id,
                ],
                [
                    'is_completed' => true,
                    'completed_at' => now(),
                ],
            );

            $ids = $versionCourse->lessons()->pluck('lessons.id');

            $count = LessonProgress::where('user_id', $request->user()->id)
                ->where('is_completed', true)
                ->whereIn('lesson_id', $ids)
                ->count();

            $percent = $ids->count()
                ? (int) round($count * 100 / $ids->count())
                : 0;

            $enrollment->update([
                'progress_percent' => $percent,
                'completed_at' => $percent === 100
                    ? ($enrollment->completed_at ?? now())
                    : null,
            ]);

            return response()->json([
                'progress_percent' => $percent,
                'lesson_id' => $lesson->id,
            ]);
        });
    }

    public function submitProject(Request $request, Course $course, \App\Models\CodingProject $project)
    {
        $this->enrollment($request, $course);
        abort_unless($project->course_id === $course->id, 404);
        $data = $request->validate(['submission_url' => ['required', 'url', 'max:2048', 'starts_with:https://']]);
        DB::table('student_project_submissions')->updateOrInsert(
            ['user_id' => $request->user()->id, 'project_id' => $project->id],
            ['submission_url' => $data['submission_url'], 'grade' => null, 'feedback' => null, 'reviewed_at' => null, 'updated_at' => now(), 'created_at' => now()]
        );
        return response()->json(['project_id' => $project->id, 'submission_url' => $data['submission_url']]);
    }

    private function allowedQuiz(
        Request $request,
        Course $course,
        Quiz $quiz,
    ): Course {
        $enrollment = $this->enrollment($request, $course);
        $versionCourse = $this->versionCourse($course, $enrollment);

        $quizzes = $this->quizzes($versionCourse);
        abort_unless($quiz->is_published || (! $quiz->is_ai_generated && $quiz->question_types === null), 404);
        abort_unless($quizzes->contains('id', $quiz->id), 404);
        abort_if($quiz->available_from?->isFuture() || $quiz->available_until?->isPast(), 403,
            'This quiz is outside its availability window.');

        if ($quiz->quizzable_type === (new Course)->getMorphClass()) {
            $ids = $quizzes
                ->where(
                    'quizzable_type',
                    '!=',
                    (new Course)->getMorphClass(),
                )
                ->pluck('id');

            $passed = QuizAttempt::where('user_id', $request->user()->id)
                ->where('passed', true)
                ->whereIn('quiz_id', $ids)
                ->distinct()
                ->count('quiz_id');

            abort_unless(
                $ids->count() >= 3 && $passed >= 3,
                403,
                'Pass three quizzes to unlock the final exam.',
            );
        }

        return $versionCourse;
    }

    public function quiz(Request $request, Course $course, Quiz $quiz)
    {
        $versionCourse = $this->allowedQuiz($request, $course, $quiz);
        // New manual quizzes must be entered through the attempt-creating POST route,
        // which enforces attempt limits and a server-side deadline.
        abort_unless($quiz->question_types === null, 404);
        $quiz->load(['questions.options']);

        return [
            'id' => $quiz->id,
            'title' => $quiz->title,
            'pass_score' => $quiz->pass_score,
            'attempts' => $quiz->attempts()->where('user_id', $request->user()->id)
                ->latest('id')->get(['id', 'score', 'passed', 'submitted_at']),
            'questions' => $quiz->questions->map(fn ($question) => [
                'id' => $question->id,
                'question_text' => $question->question_text,
                'options' => $question->options->map(fn ($option) => [
                    'id' => $option->id,
                    'option_text' => $option->option_text,
                ]),
            ]),
        ];
    }

    public function startManualQuiz(Request $request, Course $course, Quiz $quiz)
    {
        $this->allowedQuiz($request, $course, $quiz);
        abort_unless(! $quiz->is_ai_generated, 404);
        if ($quiz->question_types === null) {
            return $this->quiz($request, $course, $quiz);
        }
        abort_if($quiz->questions()->doesntExist(), 409, 'This quiz has no questions.');

        return DB::transaction(function () use ($request, $quiz) {
            $request->user()->newQuery()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $attempts = $quiz->attempts()->where('user_id', $request->user()->id)->orderByDesc('attempt_number')->get();
            $latest = $attempts->first();
            if ($latest && $latest->status === 'in_progress' && $latest->expires_at?->isFuture()) {
                return $this->manualAttemptPayload($quiz, $request->user()->id, $latest);
            }
            if ($latest && $latest->status === 'in_progress' && $latest->expires_at?->isPast()) {
                $latest->update(['status' => 'expired']);
            }
            abort_if($attempts->count() >= $quiz->max_attempts, 403, 'You have used all attempts for this quiz.');

            $number = ((int) $quiz->attempts()->where('user_id', $request->user()->id)->max('attempt_number')) + 1;
            $attempt = $quiz->attempts()->create([
                'user_id' => $request->user()->id,
                'attempt_number' => $number,
                'status' => 'in_progress',
                'started_at' => now(),
                'expires_at' => now()->addMinutes($quiz->duration_minutes),
                'config_snapshot' => $quiz->only(['title', 'pass_score', 'total_marks', 'duration_minutes', 'max_attempts']),
            ]);

            return $this->manualAttemptPayload($quiz, $request->user()->id, $attempt);
        });
    }

    private function manualAttemptPayload(Quiz $quiz, int $userId, QuizAttempt $attempt): array
    {
        $quiz->load(['questions.options' => fn ($query) => $query->select('id', 'question_id', 'option_text')]);
        return [
            'id' => $quiz->id,
            'title' => $quiz->title,
            'pass_score' => $quiz->pass_score,
            'attempt_id' => $attempt->id,
            'expires_at' => $attempt->expires_at,
            'attempts' => $quiz->attempts()->where('user_id', $userId)->whereNotNull('submitted_at')
                ->latest('id')->get(['id', 'score', 'passed', 'submitted_at']),
            'questions' => $quiz->questions->map(fn ($question) => [
                'id' => $question->id,
                'question_text' => $question->question_text,
                'options' => $question->options->map(fn ($option) => [
                    'id' => $option->id,
                    'option_text' => $option->option_text,
                ]),
            ]),
        ];
    }

    public function submit(Request $request, Course $course, Quiz $quiz)
    {
        $this->allowedQuiz($request, $course, $quiz);
        abort_if($quiz->question_types !== null, 409, 'Start a quiz attempt before submitting answers.');

        $data = $request->validate([
            'answers' => 'required|array',
            'answers.*' => 'required|integer',
        ]);

        $quiz->load('questions.options');
        abort_if($quiz->questions->isEmpty(), 422, 'This quiz has no questions yet.');

        $answers = [];

        foreach ($quiz->questions as $question) {
            $option = $question->options->firstWhere(
                'id',
                $data['answers'][$question->id] ?? null,
            );

            abort_unless($option, 422, 'Please answer every question.');

            $answers[] = [
                'question_id' => $question->id,
                'option_id' => $option->id,
                'is_correct' => $option->is_correct,
            ];
        }

        return DB::transaction(function () use ($request, $quiz, $answers) {
            $fraction = collect($answers)->where('is_correct', true)->count() / count($answers);
            $score = (int) round($fraction * 100);

            // Serialize submissions for this student before allocating the next attempt number.
            $request->user()->newQuery()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $lastNumber = $quiz->attempts()->where('user_id', $request->user()->id)->max('attempt_number');
            $attempt = QuizAttempt::create([
                'user_id' => $request->user()->id,
                'quiz_id' => $quiz->id,
                'attempt_number' => $lastNumber + 1,
                'status' => 'completed',
                'earned_marks' => round($quiz->total_marks * $fraction, 2),
                'published_at' => now(),
                'score' => $score,
                'passed' => $score >= $quiz->pass_score,
                'submitted_at' => now(),
            ]);

            $attempt->answers()->createMany($answers);

            return response()->json([
                'score' => $score,
                'passed' => $attempt->passed,
                'pass_score' => $quiz->pass_score,
                'attempt' => $attempt->only(['id', 'score', 'passed', 'submitted_at']),
            ]);
        });
    }

    public function submitManualAttempt(Request $request, Course $course, Quiz $quiz, QuizAttempt $attempt)
    {
        $this->allowedQuiz($request, $course, $quiz);
        abort_unless(! $quiz->is_ai_generated && $quiz->question_types !== null
            && (int) $attempt->quiz_id === (int) $quiz->id
            && (int) $attempt->user_id === (int) $request->user()->id, 404);
        abort_if($attempt->status !== 'in_progress' || $attempt->submitted_at, 409, 'This attempt is already submitted.');
        if ($attempt->expires_at?->isPast()) {
            $attempt->update(['status' => 'expired']);
            abort(409, 'The quiz time limit has expired.');
        }

        $data = $request->validate(['answers' => 'required|array', 'answers.*' => 'required|integer']);
        $quiz->load('questions.options');
        abort_if($quiz->questions->isEmpty(), 422, 'This quiz has no questions yet.');
        $answers = [];
        foreach ($quiz->questions as $question) {
            $option = $question->options->firstWhere('id', $data['answers'][$question->id] ?? null);
            abort_unless($option, 422, 'Please answer every question.');
            $answers[] = ['question_id' => $question->id, 'option_id' => $option->id, 'is_correct' => $option->is_correct];
        }

        return DB::transaction(function () use ($quiz, $attempt, $answers) {
            $locked = QuizAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
            abort_if($locked->status !== 'in_progress' || $locked->submitted_at, 409, 'This attempt is already submitted.');
            abort_if($locked->expires_at?->isPast(), 409, 'The quiz time limit has expired.');
            $fraction = collect($answers)->where('is_correct', true)->count() / count($answers);
            $score = (int) round($fraction * 100);
            $locked->update([
                'status' => 'completed', 'submitted_at' => now(), 'published_at' => now(),
                'score' => $score, 'passed' => $score >= $quiz->pass_score,
                'earned_marks' => round($quiz->total_marks * $fraction, 2),
            ]);
            $locked->answers()->createMany($answers);
            return [
                'score' => $score, 'passed' => (bool) $locked->passed, 'pass_score' => $quiz->pass_score,
                'attempt' => $locked->only(['id', 'score', 'passed', 'submitted_at']),
            ];
        });
    }
}
