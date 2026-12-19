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
        $workspace = $revisions->readWorkspace($canonical);
        $data = $workspace->load(['sections:id,course_id,title,order', 'sections.lessons:id,section_id,title,type,order'])
            ->only('id', 'canonical_course_id', 'title', 'status', 'sections');
        $data['course_id'] = $canonical->id;
        $data['quiz_source_id'] = $workspace->id;
        $data['can_edit'] = $revisions->present($canonical, $workspace)['can_edit'];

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
        $request->validate(['is_published' => 'required|boolean']);

        return $this->quizzes->publish($request->user(), $quiz, $request->boolean('is_published'));
    }

    public function destroy(Request $request, int $quiz)
    {
        $this->quizzes->delete($request->user(), $quiz);

        return response()->noContent();
    }
}
