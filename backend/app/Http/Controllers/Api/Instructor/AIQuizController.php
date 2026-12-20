<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\AIQuizRequest;
use App\Services\Instructor\AIQuizService;
use App\Services\Instructor\CourseRevisionService;
use App\Services\Instructor\QuizBlueprintService;
use Illuminate\Http\Request;

class AIQuizController extends Controller
{
    public function __construct(private readonly AIQuizService $quizzes)
    {
    }

    public function sources(Request $request, int $course, CourseRevisionService $revisions)
    {
        $canonical = $request->user()->courses()->findOrFail($course);
        $workspace = $revisions->quizWorkspace($canonical, $request->user());
        $sections = [];
        foreach ($workspace->sections()->with('lessons')->orderBy('order')->get() as $section) {
            $originalSectionId = $revisions->originalQuizTargetId('section', (int) $section->id, $workspace);
            if ($originalSectionId === null) continue;
            $lessons = [];
            foreach ($section->lessons as $lesson) {
                $originalLessonId = $revisions->originalQuizTargetId('lesson', (int) $lesson->id, $workspace);
                if ($originalLessonId === null) continue;
                $lessons[] = [
                    'id' => $originalLessonId,
                    'section_id' => $originalSectionId,
                    'title' => $lesson->title,
                    'type' => $lesson->type,
                    'order' => $lesson->order,
                ];
            }
            $sections[] = [
                'id' => $originalSectionId,
                'course_id' => $canonical->id,
                'title' => $section->title,
                'order' => $section->order,
                'lessons' => $lessons,
            ];
        }
        $data = [
            'id' => $canonical->id,
            'canonical_course_id' => null,
            'title' => $workspace->title,
            'status' => $canonical->status,
            'sections' => $sections,
            'content_version_id' => $workspace->id,
        ];
        $data['course_id'] = $canonical->id;
        $data['quiz_source_id'] = $canonical->id;
        $data['can_edit'] = $canonical->status !== 'archived';
        $data['student_version'] = $canonical->status === 'published';

        return response()->json($data);
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'course_id' => 'sometimes|integer|min:1',
            'is_published' => 'sometimes|boolean',
            'page' => 'sometimes|integer|min:1',
        ]);

        $query = $this->quizzes->owned($request->user(), $filters['course_id'] ?? null);
        if (isset($filters['is_published'])) {
            $query->where('is_published', $filters['is_published']);
        }

        return $query->latest('id')->paginate(12)->withQueryString();
    }

    public function show(Request $request, int $quiz)
    {
        return $this->quizzes->owned($request->user())->findOrFail($quiz);
    }

    public function blueprint(Request $request, int $quiz, QuizBlueprintService $blueprints)
    {
        return $blueprints->inspect($request->user(), $quiz);
    }

    public function generateBlueprint(Request $request, int $quiz, QuizBlueprintService $blueprints)
    {
        $request->validate(['regenerate' => ['sometimes', 'boolean']]);

        return $blueprints->generate($request->user(), $quiz, $request->boolean('regenerate'));
    }

    public function store(AIQuizRequest $request)
    {
        return response()->json($this->quizzes->save($request->user(), $request->validated()), 201);
    }

    public function update(AIQuizRequest $request, int $quiz)
    {
        return $this->quizzes->save($request->user(), $request->validated(), $quiz);
    }

    public function publication(Request $request, int $quiz)
    {
        $data = $request->validate([
            'is_published' => 'required|boolean',
            'blueprint_reviewed' => ['sometimes', 'boolean'],
        ]);

        return $this->quizzes->publish($request->user(), $quiz, $request->boolean('is_published'),
            $request->boolean('blueprint_reviewed'));
    }

    public function destroy(Request $request, int $quiz)
    {
        $this->quizzes->delete($request->user(), $quiz);

        return response()->noContent();
    }
}
