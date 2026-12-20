<?php

namespace Tests\Feature\Instructor;

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseVersion;
use App\Models\Quiz;
use App\Models\User;
use App\Services\Instructor\CourseRevisionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AIQuizTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/instructor/quizzes';

    private User $owner;

    private Course $course;

    private array $data;

    private function prepareReviewedBlueprint(int $quizId): void
    {
        $section = $this->course->sections()->first() ?? $this->course->sections()->create(['title' => 'Quiz source']);
        if (! $section->lessons()->exists()) {
            $section->lessons()->create(['type' => 'reading', 'title' => 'Lesson', 'content' => 'PHP variables and values.']);
        }
        $quiz = Quiz::findOrFail($quizId);
        $content = app(\App\Services\Instructor\QuizContentExtractor::class)->extract($quiz);
        $config = $quiz->only(['quizzable_type', 'quizzable_id', 'difficulty', 'programming_language',
            'questions_count', 'question_types', 'total_marks']);
        $quiz->generation_blueprint = [
            'version' => 1,
            'fingerprint' => hash('sha256', json_encode([$config, $content['lessons']], JSON_THROW_ON_ERROR)),
            'generated_at' => now()->toISOString(),
            'slots' => array_fill(0, $quiz->questions_count, ['order' => 1, 'topic' => 'Variables', 'objective' => 'Use variables']),
        ];
        $quiz->save();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['role' => 'instructor', 'status' => 'active']);
        $category = Category::create(['name' => 'Programming', 'slug' => 'programming-test']);
        $this->course = $this->owner->courses()->create([
            'category_id' => $category->id, 'title' => 'PHP', 'status' => 'draft',
        ]);
        $this->data = [
            'title' => 'Basics', 'course_id' => $this->course->id,
            'quizzable_type' => 'course', 'quizzable_id' => $this->course->id,
            'difficulty' => 'medium', 'questions_count' => 3, 'question_types' => ['mcq' => 2, 'write_code' => 1],
            'total_marks' => 40, 'pass_score' => 60, 'duration_minutes' => 30, 'max_attempts' => 2,
            'requires_review' => true, 'programming_language' => 'PHP',
        ];
    }

    public function test_only_active_instructors_can_access_quizzes(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        foreach ([['student', 'active'], ['instructor', 'pending'], ['instructor', 'banned'], ['admin', 'active']] as [$role, $status]) {
            Sanctum::actingAs(User::factory()->create(compact('role', 'status')));
            $this->getJson(self::URL)->assertForbidden();
            $this->postJson(self::URL, $this->data)->assertForbidden();
        }
    }

    public function test_create_edit_publish_filter_unpublish_and_delete(): void
    {
        Sanctum::actingAs($this->owner);
        $id = $this->postJson(self::URL, $this->data)->assertCreated()
            ->assertJsonPath('is_published', false)->assertJsonPath('is_ai_generated', true)
            ->assertJsonPath('question_types.write_code', 1)->assertJsonPath('attempts_count', 0)
            ->assertJsonMissingPath('generation_blueprint')->json('id');
        $url = self::URL.'/'.$id;
        $this->getJson($url)->assertOk()->assertJsonPath('quizzable.title', 'PHP');
        $this->putJson($url, ['title' => 'Updated', 'available_from' => '2032-03-01T12:00:00+03:00'] + $this->data)
            ->assertOk()->assertJsonPath('title', 'Updated')->assertJsonPath('available_from', '2032-03-01T09:00:00.000000Z');
        $this->patchJson("$url/publication", ['is_published' => true, 'blueprint_reviewed' => true])->assertUnprocessable();
        $this->prepareReviewedBlueprint($id);
        $this->patchJson("$url/publication", ['is_published' => true, 'blueprint_reviewed' => true])
            ->assertOk()->assertJsonPath('is_published', true);
        $this->getJson(self::URL.'?is_published=0')->assertOk()->assertJsonPath('total', 0);
        $this->getJson(self::URL.'?is_published=1')->assertOk()->assertJsonPath('total', 1);
        $this->patchJson("$url/publication", ['is_published' => false])->assertOk()->assertJsonPath('is_published', false);
        $this->deleteJson($url)->assertNoContent();
        $this->getJson($url)->assertNotFound();
    }

    public function test_all_source_types_and_cross_instructor_protection(): void
    {
        Sanctum::actingAs($this->owner);
        $section = $this->course->sections()->create(['title' => 'Loops']);
        $lesson = $section->lessons()->create(['type' => 'reading', 'title' => 'For', 'content' => 'Private text']);
        $sources = "/api/instructor/courses/{$this->course->id}/quiz-sources";
        $this->getJson($sources)->assertOk()->assertJsonPath('sections.0.lessons.0.id', $lesson->id)
            ->assertJsonMissingPath('sections.0.lessons.0.content');
        $all = [];
        foreach ([$this->course, $section, $lesson] as $source) {
            $data = ['quizzable_type' => $source->getMorphClass(), 'quizzable_id' => $source->id] + $this->data;
            $id = $this->postJson(self::URL, $data)->assertCreated()
                ->assertJsonPath('quizzable.title', $source->title)->assertJsonMissingPath('quizzable.content')->json('id');
            $this->assertDatabaseHas('quizzes', [
                'id' => $id,
                'quizzable_type' => $source->getMorphClass(),
                'quizzable_id' => $source->id,
            ]);
            $all[$id] = $data;
        }
        $this->getJson(self::URL.'?course_id='.$this->course->id)->assertOk()->assertJsonPath('total', 3);
        $this->getJson(self::URL.'?course_id=999999')->assertOk()->assertJsonPath('total', 0);

        $other = User::factory()->create(['role' => 'instructor', 'status' => 'active']);
        Sanctum::actingAs($other);
        $this->getJson($sources)->assertNotFound();
        $this->getJson(self::URL)->assertOk()->assertJsonPath('total', 0);
        $foreign = $other->courses()->create(['category_id' => $this->course->category_id, 'title' => 'Other']);
        $ownId = $this->postJson(self::URL, [
            'course_id' => $foreign->id,
            'quizzable_id' => $foreign->id,
        ] + $this->data)->assertCreated()->json('id');
        foreach ($all as $id => $data) {
            $url = self::URL.'/'.$id;
            $this->postJson(self::URL, $data)->assertNotFound();
            $this->putJson(self::URL.'/'.$ownId, $data)->assertNotFound();
            $this->getJson($url)->assertNotFound();
            $this->putJson($url, $data)->assertNotFound();
            $this->patchJson("$url/publication", ['is_published' => true])->assertNotFound();
            $this->deleteJson($url)->assertNotFound();
        }
    }

    public function test_lesson_id_97_is_persisted_exactly_and_malformed_ids_are_rejected(): void
    {
        Sanctum::actingAs($this->owner);
        $section = $this->course->sections()->create(['title' => 'Explicit target']);
        DB::table('lessons')->insert([
            'id' => 97,
            'section_id' => $section->id,
            'title' => 'Lesson 97',
            'type' => 'reading',
            'content' => 'Target regression fixture',
            'order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->postJson(self::URL, [
            'quizzable_type' => 'lesson',
            'quizzable_id' => '97',
        ] + $this->data)->assertCreated()
            ->assertJsonPath('quizzable_type', 'lesson')
            ->assertJsonPath('quizzable_id', 97)
            ->assertJsonPath('quizzable.id', 97);

        $this->assertDatabaseHas('quizzes', [
            'id' => $response->json('id'),
            'quizzable_type' => 'lesson',
            'quizzable_id' => 97,
        ]);
        $this->postJson(self::URL, [
            'quizzable_type' => 'lesson',
            'quizzable_id' => '977x',
        ] + $this->data)->assertUnprocessable()->assertJsonValidationErrors('quizzable_id');
    }

    public function test_published_course_quizzes_use_the_active_tree_and_ignore_rejected_revisions(): void
    {
        Sanctum::actingAs($this->owner);
        $this->course->update(['status' => 'published']);
        $activeVersion = CourseVersion::create([
            'course_id' => $this->course->id, 'version_course_id' => $this->course->id,
            'version_number' => 1, 'status' => 'approved', 'author_id' => $this->owner->id,
            'activated_at' => now(),
        ]);
        $this->course->update(['active_version_id' => $activeVersion->id]);
        $section = $this->course->sections()->create(['title' => 'Active section']);
        $lesson = $section->lessons()->create(['type' => 'reading', 'title' => 'Active lesson', 'content' => 'Public version content']);

        $rejectedWorkspace = $this->course->replicate();
        $rejectedWorkspace->canonical_course_id = $this->course->id;
        $rejectedWorkspace->active_version_id = null;
        $rejectedWorkspace->status = 'draft';
        $rejectedWorkspace->save();
        $rejectedVersion = CourseVersion::create([
            'course_id' => $this->course->id, 'version_course_id' => $rejectedWorkspace->id,
            'version_number' => 2, 'status' => 'rejected', 'author_id' => $this->owner->id,
        ]);
        $rejectedSection = $rejectedWorkspace->sections()->create(['title' => 'Rejected section']);
        $rejectedLesson = $rejectedSection->lessons()->create(['type' => 'reading', 'title' => 'Rejected lesson', 'content' => 'Private rejected content']);

        $sourceUrl = "/api/instructor/courses/{$this->course->id}/quiz-sources";
        $this->getJson($sourceUrl)->assertOk()->assertJsonPath('quiz_source_id', $this->course->id)
            ->assertJsonPath('sections.0.id', $section->id)
            ->assertJsonMissing(['title' => 'Rejected section']);

        $lessonQuizId = null;
        foreach ([
            ['quizzable_type' => 'course', 'quizzable_id' => $rejectedWorkspace->id],
            ['quizzable_type' => 'section', 'quizzable_id' => $rejectedSection->id],
            ['quizzable_type' => 'lesson', 'quizzable_id' => $rejectedLesson->id],
        ] as $invalidTarget) {
            $this->postJson(self::URL, $invalidTarget + $this->data)
                ->assertUnprocessable()->assertJsonValidationErrors('quizzable_id');
        }

        foreach ([
            ['quizzable_type' => 'course', 'quizzable_id' => $this->course->id],
            ['quizzable_type' => 'section', 'quizzable_id' => $section->id],
            ['quizzable_type' => 'lesson', 'quizzable_id' => $lesson->id],
        ] as $validTarget) {
            $id = $this->postJson(self::URL, $validTarget + $this->data)->assertCreated()->json('id');
            if ($validTarget['quizzable_type'] === 'lesson') {
                $lessonQuizId = $id;
            }
            $this->assertDatabaseHas('quizzes', [
                'id' => $id,
                'quizzable_type' => $validTarget['quizzable_type'],
                'quizzable_id' => $validTarget['quizzable_id'],
            ]);
        }

        $anotherCourse = $this->owner->courses()->create([
            'category_id' => $this->course->category_id, 'title' => 'Another draft', 'status' => 'draft',
        ]);
        $this->postJson(self::URL, [
            'course_id' => $anotherCourse->id,
            'quizzable_type' => 'lesson',
            'quizzable_id' => $lesson->id,
        ] + $this->data)->assertUnprocessable()->assertJsonValidationErrors('quizzable_id');

        $this->course->update(['status' => 'published']);
        $this->prepareReviewedBlueprint($lessonQuizId);
        $this->patchJson(self::URL."/$lessonQuizId/publication", [
            'is_published' => true, 'blueprint_reviewed' => true,
        ])->assertOk()->assertJsonPath('is_published', true);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $student->enrollments()->create(['course_id' => $this->course->id, 'course_version_id' => $activeVersion->id]);
        Sanctum::actingAs($student);
        $this->getJson("/api/courses/{$this->course->id}/ai-quizzes")
            ->assertOk()->assertJsonPath('quizzes.0.id', $lessonQuizId);
    }

    public function test_ai_quiz_keeps_original_lesson_id_97_and_is_visible_on_mapped_version_lesson_977(): void
    {
        Sanctum::actingAs($this->owner);
        $this->course->update(['status' => 'published']);
        $section = $this->course->sections()->create(['title' => 'Original section']);
        $section->update(['original_section_id' => $section->id]);
        DB::table('lessons')->insert([
            'id' => 97, 'section_id' => $section->id,
            'title' => 'Original lesson 97', 'type' => 'reading', 'content' => 'Original material',
            'order' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('lessons')->where('id', 97)->update(['original_lesson_id' => 97]);
        $workspace = $this->course->replicate();
        $workspace->canonical_course_id = $this->course->id;
        $workspace->active_version_id = null;
        $workspace->status = 'draft';
        $workspace->save();
        $copiedSection = $workspace->sections()->create([
            'title' => 'Student section', 'original_section_id' => $section->id,
        ]);
        DB::table('lessons')->insert([
            'id' => 977, 'section_id' => $copiedSection->id, 'original_lesson_id' => 97,
            'title' => 'Student lesson copy', 'type' => 'reading', 'content' => 'Visible active-version content',
            'order' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $version = CourseVersion::create([
            'course_id' => $this->course->id, 'version_course_id' => $workspace->id,
            'version_number' => 1, 'status' => 'approved', 'author_id' => $this->owner->id,
            'activated_at' => now(),
        ]);
        $this->course->update(['active_version_id' => $version->id]);

        $this->getJson("/api/instructor/courses/{$this->course->id}/quiz-sources")
            ->assertOk()->assertJsonPath('sections.0.lessons.0.id', 97)
            ->assertJsonMissing(['id' => 977]);
        $quizId = $this->postJson(self::URL, [
            ...$this->data, 'quizzable_type' => 'lesson', 'quizzable_id' => 97,
        ])->assertCreated()->assertJsonPath('quizzable_id', 97)->json('id');
        $this->assertDatabaseHas('quizzes', ['id' => $quizId, 'quizzable_type' => 'lesson', 'quizzable_id' => 97]);
        $this->assertDatabaseMissing('quizzes', ['id' => $quizId, 'quizzable_id' => 977]);

        $this->prepareReviewedBlueprint($quizId);
        $this->patchJson(self::URL."/{$quizId}/publication", [
            'is_published' => true, 'blueprint_reviewed' => true,
        ])->assertOk()->assertJsonPath('is_published', true);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $student->enrollments()->create(['course_id' => $this->course->id, 'course_version_id' => $version->id]);
        Sanctum::actingAs($student);
        $this->getJson("/api/courses/{$this->course->id}/ai-quizzes")
            ->assertOk()->assertJsonPath('quizzes.0.id', $quizId)
            ->assertJsonPath('quizzes.0.quizzable_id', 97);
    }

    public function test_configuration_validation_and_availability(): void
    {
        Sanctum::actingAs($this->owner);
        foreach ([
            ['question_types' => ['other' => 3]], ['question_types' => ['mcq' => 1]],
            ['question_types' => ['mcq' => 0, 'write_code' => 3]], ['programming_language' => null],
            ['quizzable_type' => 'user'], ['total_marks' => 0], ['pass_score' => 101],
            ['duration_minutes' => 0], ['max_attempts' => 0], ['difficulty' => 'extreme'],
            ['available_from' => '2032-01-02', 'available_until' => '2032-01-01'],
            ['available_from' => '2050-01-01'], ['available_until' => '1969-01-01'],
            ['generation_blueprint' => ['private']], ['is_ai_generated' => false],
        ] as $invalid) {
            $this->postJson(self::URL, $invalid + $this->data)->assertUnprocessable();
        }
        $this->postJson(self::URL, ['quizzable_id' => 999999] + $this->data)->assertNotFound();
        $id = $this->postJson(self::URL, ['available_until' => '2020-01-01'] + $this->data)->assertCreated()->json('id');
        $this->patchJson(self::URL."/$id/publication", ['is_published' => true])->assertUnprocessable();
        $types = ['mcq', 'true_false', 'predict_output', 'fill_code', 'write_code', 'debug_code', 'arrange_blocks'];
        $this->postJson(self::URL, ['question_types' => array_fill_keys($types, 1), 'questions_count' => 7] + $this->data)
            ->assertCreated()->assertJsonCount(7, 'question_types');
    }

    public function test_quiz_creation_does_not_wait_for_a_pending_course_approval(): void
    {
        DB::table('course_submissions')->insert([
            'course_id' => $this->course->id, 'instructor_id' => $this->owner->id,
            'revision_number' => 1, 'status' => 'pending', 'snapshot' => '{}',
            'snapshot_hash' => str_repeat('a', 64), 'submitted_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Sanctum::actingAs($this->owner);
        $this->postJson(self::URL, $this->data)->assertCreated()->assertJsonPath('is_published', false);
    }

    public function test_attempt_history_is_preserved(): void
    {
        Sanctum::actingAs($this->owner);
        $id = $this->postJson(self::URL, $this->data)->assertCreated()->json('id');
        $quiz = Quiz::findOrFail($id);
        $quiz->update(['generation_blueprint' => ['topic' => 'Loops']]);
        $attempt = $quiz->attempts()->create(['user_id' => User::factory()->create()->id, 'config_snapshot' => $this->data]);
        $url = self::URL.'/'.$id;
        $this->deleteJson($url)->assertConflict();
        $section = $this->course->sections()->create(['title' => 'Basics']);
        $this->putJson($url, ['quizzable_type' => 'section', 'quizzable_id' => $section->id] + $this->data)->assertConflict();
        $this->putJson($url, ['difficulty' => 'hard'] + $this->data)->assertOk()->assertJsonPath('attempts_count', 1);
        $this->assertSame('medium', $attempt->refresh()->config_snapshot['difficulty']);
        $this->assertNull($quiz->refresh()->generation_blueprint);
    }

    public function test_traditional_player_excludes_ai_quizzes_and_supports_retakes(): void
    {
        $section = $this->course->sections()->create(['title' => 'Loops']);
        $legacy = $section->quizzes()->create(['title' => 'Traditional']);
        $question = $legacy->questions()->create(['type' => 'mcq', 'question_text' => 'Test']);
        $option = $question->options()->create(['option_text' => 'Yes', 'is_correct' => true]);
        Sanctum::actingAs($this->owner);
        $this->getJson(self::URL.'/'.$legacy->id)->assertNotFound();
        $this->deleteJson(self::URL.'/'.$legacy->id)->assertNotFound();
        $ai = $this->postJson(self::URL, $this->data)->assertCreated()->json('id');
        $this->course->update(['status' => 'published']);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $student->enrollments()->create(['course_id' => $this->course->id]);
        Sanctum::actingAs($student);
        $course = "/api/courses/{$this->course->id}";
        $this->getJson("$course/player")->assertOk()->assertJsonCount(1, 'quizzes')->assertJsonPath('quizzes.0.id', $legacy->id);
        $this->getJson("$course/quizzes/$ai")->assertNotFound();
        $this->postJson("$course/quizzes/$ai", [])->assertNotFound();
        for ($i = 1; $i <= 2; $i++) {
            $this->postJson("$course/quizzes/{$legacy->id}", ['answers' => [$question->id => $option->id]])
                ->assertOk()->assertJsonPath('score', 100);
            $this->assertDatabaseHas('quiz_attempts', [
                'quiz_id' => $legacy->id, 'attempt_number' => $i, 'status' => 'completed', 'earned_marks' => 100,
            ]);
        }
    }
}
