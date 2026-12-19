<?php

namespace App\Services\Instructor;

use App\Models\QuizAttempt;
use App\Models\QuizAttemptQuestion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class QuizReviewService
{
    public function __construct(private readonly AIQuizService $quizzes) {}

    public function show(User $teacher, int $quiz, int $id): array
    {
        return DB::transaction(fn () => $this->present($this->load($teacher, $quiz, $id)));
    }

    public function change(User $teacher, int $quiz, int $id, string $action, array $input): array
    {
        return DB::transaction(function () use ($teacher, $quiz, $id, $action, $input) {
            $attempt = $this->load($teacher, $quiz, $id, true);
            $current = $this->present($attempt);
            abort_unless(hash_equals($current['version'], $input['version']), 409,
                'This review has changed. Reload the attempt before continuing.');
            abort_unless($current['can_edit'], 409, 'Automatic grading must finish first.');
            abort_if($action !== 'edit' && $current['unmarked_question_ids'], 409,
                'Grade every question marked for manual review before approval or publication.');

            if ($action === 'edit') {
                $this->edit($attempt, $teacher, $input);
            } elseif ($action === 'approve') {
                abort_unless($current['can_approve'], 409, 'Only an unapproved review can be approved.');
                $attempt->reviewed_by = $teacher->id;
                $attempt->reviewed_at = now();
            } elseif ($action === 'publish') {
                abort_unless($current['can_publish'], 409, 'Approve the current review before publishing.');
                $attempt->status = 'completed';
                $attempt->published_at = now();
            } else {
                abort(404);
            }

            $this->recalculate($attempt);
            $attempt->save();

            return $this->present($attempt);
        });
    }

    private function load(User $teacher, int $quiz, int $id, bool $write = false): QuizAttempt
    {
        $attempt = $this->quizzes->submittedAttempts($teacher, $quiz)
            ->lock($write)->findOrFail($id);
        $attempt->load('user:id,name');
        // Always lock the attempt before its questions, in the same order as the grader.
        $questions = $attempt->questions()->lock($write)->get([
            'id', 'order', 'type', 'question_text', 'options', 'starter_code', 'student_answer',
            'marks', 'auto_marks', 'override_marks', 'instructor_feedback', 'grading_results',
        ]);

        return $attempt->setRelation('questions', $questions);
    }

    private function present(QuizAttempt $attempt): array
    {
        $settings = $attempt->config_snapshot['settings'];
        $pending = $attempt->status === 'pending_review' && ! $attempt->published_at;
        $published = $attempt->status === 'completed' && $attempt->published_at?->lte(now());
        $approved = $attempt->reviewed_at && $attempt->reviewed_by;
        $editable = ($pending || $published) && $attempt->questions->isNotEmpty()
            && $attempt->questions->every(fn ($q) => $q->auto_marks !== null || $q->manualGrading());
        $manual = $attempt->questions->filter(fn ($q) => $q->manualGrading());
        $unmarked = $manual->filter(fn ($q) => $q->needsManualMark())->pluck('id')->all();
        $graded = $editable && ! $unmarked;

        $data = $attempt->only([
            'id', 'quiz_id', 'attempt_number', 'status', 'submitted_at', 'reviewed_by',
            'reviewed_at', 'published_at', 'instructor_feedback',
        ]) + [
            'student_name' => $attempt->user?->name,
            'quiz' => array_intersect_key($settings, array_flip([
                'title', 'programming_language', 'questions_count', 'total_marks', 'pass_score', 'requires_review',
            ])),
            'requires_review' => (bool) ($settings['requires_review'] ?? false) || $manual->isNotEmpty(),
            'unmarked_question_ids' => $unmarked,
            'can_edit' => $editable,
            'can_approve' => $graded && $pending && ! $approved,
            'can_publish' => $graded && $pending && $approved,
            'questions' => $attempt->questions->map(fn (QuizAttemptQuestion $q) => $q->only([
                'id', 'order', 'type', 'question_text', 'options', 'starter_code',
                'marks', 'auto_marks', 'override_marks', 'instructor_feedback',
            ]) + [
                'student_answer' => $q->student_answer['value'] ?? null,
                'needs_manual_mark' => $q->needsManualMark(),
                'earned_marks' => $q->override_marks ?? $q->auto_marks,
                'grading' => $q->gradingSummary(),
            ])->all(),
        ];
        if ($graded) {
            $data += $attempt->only(['earned_marks', 'score', 'passed']);
        }

        // Content-based concurrency check also catches two edits in the same timestamp second.
        $data['version'] = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));

        return $data;
    }

    private function edit(QuizAttempt $attempt, User $teacher, array $input): void
    {
        abort_if($attempt->published_at && ($input['confirm_published'] ?? false) !== true, 409,
            'Confirm that the correction will be visible to the student immediately.');

        $questions = $attempt->questions->keyBy('id');
        $changed = false;
        foreach ($input['questions'] ?? [] as $index => $edit) {
            $question = $questions->get($edit['question_id']);
            abort_unless($question, 404, 'Question not found for this attempt.');
            if (isset($edit['override_marks']) && (float) $edit['override_marks'] > (float) $question->marks) {
                throw ValidationException::withMessages([
                    "questions.$index.override_marks" => "The maximum mark is $question->marks.",
                ]);
            }
            if ($attempt->published_at && $question->manualGrading()
                && array_key_exists('override_marks', $edit) && $edit['override_marks'] === null) {
                throw ValidationException::withMessages([
                    "questions.$index.override_marks" => 'A published manual question must keep a mark.',
                ]);
            }
            $question->fill(array_intersect_key($edit, array_flip(['override_marks', 'instructor_feedback'])));
            if ($question->isDirty()) {
                $question->save();
                $changed = true;
            }
        }

        if (array_key_exists('instructor_feedback', $input)) {
            $attempt->instructor_feedback = $input['instructor_feedback'];
        }
        if ($changed || $attempt->isDirty('instructor_feedback')) {
            // Draft changes invalidate approval. Explicit live corrections stay published.
            $attempt->reviewed_by = $attempt->published_at ? $teacher->id : null;
            $attempt->reviewed_at = $attempt->published_at ? now() : null;
        }
    }

    private function recalculate(QuizAttempt $attempt): void
    {
        $settings = $attempt->config_snapshot['settings'];
        $total = ($settings['total_marks'] ?? 0) * 100;
        abort_if($total <= 0 || ! isset($settings['pass_score'])
            || $attempt->questions->count() !== ($settings['questions_count'] ?? 0)
            || (int) round($attempt->questions->sum('marks') * 100) !== $total, 409,
            'The saved questions do not match the attempt settings.');

        $earned = 0;
        foreach ($attempt->questions as $question) {
            $mark = $question->override_marks ?? $question->auto_marks;
            if ($mark === null) {
                abort_unless($question->needsManualMark() && ! $attempt->published_at, 409, 'A manual mark is required.');
                // Numeric columns are non-nullable. Never return their defaults as a grade.
                $attempt->fill(['earned_marks' => 0, 'score' => 0, 'passed' => false]);

                return;
            }
            abort_if($mark < 0 || $mark > $question->marks, 409, 'Invalid saved marks.');
            $earned += (int) round((float) $mark * 100);
        }

        // The automatic grader retains half-cents until the percentage is calculated.
        // When the last override is cleared, recover that exact original percentage.
        $halfCents = $earned * 2;
        if ($attempt->questions->every(fn ($q) => $q->override_marks === null)) {
            $halfCents = $attempt->questions->sum(fn ($q) => $q->automaticHalfCents());
        }
        $attempt->earned_marks = $earned / 100;
        $attempt->score = intdiv($halfCents * 100 + $total, 2 * $total);
        $attempt->passed = $attempt->score >= $settings['pass_score'];
    }
}
