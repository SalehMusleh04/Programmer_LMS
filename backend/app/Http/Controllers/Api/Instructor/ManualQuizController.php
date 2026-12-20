<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\ManualQuizRequest;
use App\Services\Instructor\ManualQuizService;
use Illuminate\Http\Request;

class ManualQuizController extends Controller
{
    public function __construct(private readonly ManualQuizService $quizzes) {}

    public function index(Request $request)
    {
        return $this->quizzes->index($request->user());
    }

    public function show(Request $request, int $quiz)
    {
        return $this->quizzes->show($request->user(), $quiz);
    }

    public function store(ManualQuizRequest $request)
    {
        return response()->json($this->quizzes->save($request->user(), $request->validated()), 201);
    }

    public function update(ManualQuizRequest $request, int $quiz)
    {
        return $this->quizzes->save($request->user(), $request->validated(), $quiz);
    }

    public function publication(Request $request, int $quiz)
    {
        $request->validate(['is_published' => ['required', 'boolean']]);
        return $this->quizzes->publish($request->user(), $quiz, $request->boolean('is_published'));
    }

    public function destroy(Request $request, int $quiz)
    {
        $this->quizzes->delete($request->user(), $quiz);
        return response()->noContent();
    }
}
