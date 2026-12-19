<?php

namespace Tests\Feature\Instructor;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Models\User;
use Database\Seeders\QuizTestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class QuizBlueprintTest extends TestCase
{
    use RefreshDatabase;

    private Quiz $quiz;

    private Course $course;

    private Lesson $lesson;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.gemini.key' => 'fixture-key', 'services.gemini.ca_bundle' => null]);
        Http::preventStrayRequests();
        $this->seed(QuizTestSeeder::class);
        $this->course = Course::where('title', 'Python Basics - Quiz Lab')->firstOrFail();
        $this->lesson = $this->course->sections->first()->lessons->first();
        $this->quiz = $this->lesson->quizzes()->create([
            'title' => 'Private Quiz', 'is_ai_generated' => true, 'difficulty' => 'medium',
            'questions_count' => 3, 'total_marks' => 10, 'programming_language' => 'Python',
            'question_types' => ['mcq' => 2, 'write_code' => 1],
        ]);
        $this->url = '/api/instructor/quizzes/'.$this->quiz->id.'/blueprint';
    }

    private function objectives(int $count = 3): array
    {
        return array_map(fn ($i) => [
            'order' => $i, 'topic' => "Topic $i", 'objective' => "Apply objective $i",
        ], range(1, $count));
    }

    private function response(?array $rows = null): array
    {
        return ['candidates' => [[
            'finishReason' => 'STOP',
            'content' => ['parts' => [['text' => json_encode(['objectives' => $rows ?? $this->objectives()])]]],
        ]]];
    }

    public function test_inspection_and_generation_are_owner_only(): void
    {
        $this->getJson($this->url)->assertUnauthorized();
        $this->postJson($this->url)->assertUnauthorized();
        Sanctum::actingAs($this->course->students->first());
        $this->postJson($this->url)->assertForbidden();
        Sanctum::actingAs(User::factory()->create(['role' => 'instructor', 'status' => 'active']));
        $this->getJson($this->url)->assertNotFound();
        $this->postJson($this->url)->assertNotFound();
        Sanctum::actingAs($this->course->instructor);
        $this->quiz->update(['is_ai_generated' => false]);
        $this->postJson($this->url)->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_real_lesson_scope_and_exact_marks_are_preserved_on_repeat(): void
    {
        Sanctum::actingAs($this->course->instructor);
        Http::fake(['*' => Http::response($this->response(array_reverse($this->objectives())))]);
        $this->getJson($this->url)->assertOk()->assertJsonPath('status', 'not_generated')
            ->assertJsonPath('content.included_lessons', 1)->assertJsonMissingPath('content.lessons');
        Http::assertNothingSent();
        $plan = $this->postJson($this->url)->assertOk()->assertJsonPath('status', 'ready')
            ->assertJsonPath('blueprint.slots.0.topic', 'Topic 1')
            ->assertJsonMissingPath('blueprint.fingerprint')->json('blueprint');
        $this->assertSame([3.34, 3.33, 3.33], array_column($plan['slots'], 'marks'));
        $this->assertSame(['mcq', 'write_code', 'mcq'], array_column($plan['slots'], 'type'));
        $this->assertEquals($plan['slots'], $this->quiz->refresh()->generation_blueprint['slots']);
        $this->postJson($this->url)->assertOk()->assertJsonPath('blueprint', $plan);
        $this->getJson($this->url)->assertOk()->assertJsonPath('blueprint', $plan);
        $this->getJson('/api/instructor/quizzes/'.$this->quiz->id)->assertOk()->assertJsonMissingPath('generation_blueprint');
        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) {
            $input = json_decode($request['contents'][0]['parts'][0]['text'], true);

            return $request->hasHeader('x-goog-api-key', 'fixture-key')
                && ! str_contains($request->url(), 'fixture-key')
                && $request['generationConfig']['responseMimeType'] === 'application/json'
                && array_column($input['lessons'], 'id') === [$this->lesson->id]
                && $input['lessons'][0]['text'] === $this->lesson->content
                && ! str_contains($request->body(), $this->course->instructor->email);
        });
    }

    public function test_all_seven_types_with_fifteen_questions_and_one_hundred_marks(): void
    {
        Sanctum::actingAs($this->course->instructor);
        $types = ['mcq' => 3, 'true_false' => 2, 'predict_output' => 2, 'fill_code' => 3,
            'write_code' => 3, 'debug_code' => 1, 'arrange_blocks' => 1];
        $this->quiz->update(['questions_count' => 15, 'total_marks' => 100, 'question_types' => $types]);
        Http::fake(['*' => Http::response($this->response($this->objectives(15)))]);

        $slots = $this->postJson($this->url)->assertOk()->assertJsonCount(15, 'blueprint.slots')->json('blueprint.slots');
        $this->assertEquals($types, array_count_values(array_column($slots, 'type')));
        $this->assertSame(array_merge(array_fill(0, 10, 6.67), array_fill(0, 5, 6.66)), array_column($slots, 'marks'));
        $this->postJson($this->url)->assertOk()->assertJsonPath('blueprint.slots', $slots);
        Http::assertSentCount(1);
    }

    public function test_section_and_course_scope_and_changed_content(): void
    {
        Sanctum::actingAs($this->course->instructor);
        Http::fake(['*' => Http::response($this->response())]);
        $this->quiz->quizzable()->associate($this->lesson->section);
        $this->quiz->save();
        $this->getJson($this->url)->assertOk()->assertJsonPath('content.included_lessons', 2);
        $this->quiz->quizzable()->associate($this->course);
        $this->quiz->save();
        $slots = $this->postJson($this->url)->assertOk()->assertJsonPath('content.included_lessons', 4)->json('blueprint.slots');
        $this->assertSame($this->course->sections->flatMap->lessons->pluck('id')->all(), array_merge(...array_column($slots, 'lesson_ids')));
        $this->lesson->update(['content' => 'Updated text']);
        $this->getJson($this->url)->assertOk()->assertJsonPath('status', 'stale')->assertJsonPath('blueprint', null);
        $this->postJson($this->url)->assertOk()->assertJsonPath('status', 'ready');
        Http::assertSentCount(2);
    }

    public function test_missing_text_video_urls_and_oversized_lessons_do_not_call_gemini(): void
    {
        Sanctum::actingAs($this->course->instructor);
        $this->lesson->update(['type' => 'video', 'content' => null, 'video_url' => 'https://example.org/demo']);
        $this->getJson($this->url)->assertOk()->assertJsonPath('content.ready', false)
            ->assertJsonPath('content.lessons_without_text', 1);
        $this->postJson($this->url)->assertUnprocessable()->assertJsonValidationErrors('content');
        $this->lesson->update(['content' => str_repeat('x', 50001)]);
        $this->postJson($this->url)->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_duplicate_slots_extra_answers_and_truncated_responses_cannot_replace_a_valid_plan(): void
    {
        Sanctum::actingAs($this->course->instructor);
        $duplicate = $this->objectives();
        $duplicate[1]['order'] = 1;
        $unsafe = $this->objectives();
        $unsafe[0]['answer'] = 'confidential';
        $partial = $this->response();
        $partial['candidates'][0]['finishReason'] = 'MAX_TOKENS';
        Http::fakeSequence()->push($this->response())->push($this->response($duplicate))
            ->push($this->response($unsafe))->push($partial)->push($this->response([]));
        $this->postJson($this->url)->assertOk();
        $saved = $this->quiz->refresh()->generation_blueprint;
        for ($i = 0; $i < 4; $i++) {
            $this->postJson($this->url, ['regenerate' => true])->assertStatus(502)->assertDontSee('confidential');
            $this->assertSame($saved, $this->quiz->refresh()->generation_blueprint);
        }
    }

    public function test_configuration_network_and_quota_errors_are_sanitized(): void
    {
        Sanctum::actingAs($this->course->instructor);
        config(['services.gemini.key' => null]);
        $this->postJson($this->url)->assertStatus(503);
        Http::assertNothingSent();
        config(['services.gemini.key' => 'fixture-key']);
        Http::fakeSequence()->push('fixture-key', 429)->push('fixture-key', 403)
            ->push(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => 'bad JSON']]]]]])
            ->pushFailedConnection();
        foreach ([429, 503, 502, 503] as $status) {
            $this->postJson($this->url)->assertStatus($status)->assertDontSee('fixture-key');
        }
        $this->assertNull($this->quiz->refresh()->generation_blueprint);
    }

    public function test_concurrent_requests_and_edits_cannot_overwrite_a_plan(): void
    {
        Sanctum::actingAs($this->course->instructor);
        $lock = Cache::lock('quiz-blueprint:'.$this->quiz->id, 90);
        $lock->get();
        $this->postJson($this->url)->assertConflict();
        $lock->release();
        Http::assertNothingSent();
        Http::fake(function () {
            $this->lesson->update(['content' => 'New version while waiting']);

            return Http::response($this->response());
        });
        $this->postJson($this->url)->assertConflict();
        $this->assertNull($this->quiz->refresh()->generation_blueprint);
    }
}
