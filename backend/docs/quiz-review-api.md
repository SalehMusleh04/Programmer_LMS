# Instructor quiz review API

Use the existing Sanctum session for an active instructor. Send JSON with `Accept: application/json` and `Content-Type: application/json`. Only the owner of the AI quiz can review a submitted personalized attempt.

The base path below is `/api/instructor/quizzes/{quiz}/attempts/{attempt}/review`. Use the attempt ID from the paginated `GET /api/instructor/quizzes/{quiz}/attempts` list. The attempt number is for display.

| Method | Path | Purpose |
| --- | --- | --- |
| GET | Base | Load the saved questions, student answers, code, automatic grading results and current review |
| PATCH | Base | Save feedback and individual mark overrides together |
| POST | Base + `/approve` | Approve the current draft without releasing it |
| POST | Base + `/publish` | Release the approved result to the student |

All successful requests return HTTP 200 and the complete current review. Use the returned `version` for the next write. Treat it as an opaque string. On HTTP 409, reload and check the new state before submitting another change.

## Reading the review

- `quiz` contains the original title, language, question count, total marks, passing percentage and review policy for this attempt.
- `questions` is ordered. Each item contains the prompt, type, options, starter code, student answer, possible marks, automatic marks, override, effective earned marks, feedback and a safe grading summary.
- Multiple choice answers are zero-based option indices. True/false answers are booleans. Block order is a list of option indices. Programming and output answers are strings. A null answer means unanswered. Preserve whitespace and render code and feedback as plain text.
- `grading.cases` contains verdicts only. Answer keys, reference programs, explanations, test inputs, expected outputs and runner tokens stay on the server.
- `can_edit`, `can_approve` and `can_publish` control the available actions. While grading is incomplete the review is read-only. Use the existing grading retry flow if grading is blocked.
- The attempt list includes `reviewed_at` and `published_at`. An approved draft stays in `pending_review` with a reviewer and review time until publication.

## Contradictory reference outputs

When a reference program runs successfully but its output disagrees with the saved tests, the grader continues with the other questions. It keeps the affected question's automatic mark null and records `grading.state = manual_review` and `grading.reason = reference_mismatch`. The attempt must go through approval and publication even if `quiz.requires_review` was false in the original settings. Use the top-level `requires_review` for the effective policy.

The instructor grading and review endpoints list `unmarked_question_ids` and flag each outstanding question with `needs_manual_mark`. Save an explicit `override_marks` for each one. Zero is valid. The API withholds totals and rejects approval and publication while marks are missing. Clearing a manual mark before publication makes it outstanding again. A manual mark on a published result can be corrected but cannot be cleared.

## Saving a draft

Example PATCH body, substituting the current version and an actual attempt question ID

```json
{
  "version": "<version from the most recent response>",
  "instructor_feedback": "Good progress on conditionals.",
  "questions": [
    {
      "question_id": 19,
      "override_marks": "3.95",
      "instructor_feedback": "Check the negative input case."
    }
  ]
}
```

Omitted fields are unchanged. Use `null` to remove feedback or restore automatic marks. A numeric zero is a real override. Each mark must be between zero and the question maximum with up to two decimal places. Include at most 100 distinct questions. Feedback limits are 5,000 characters overall and 2,000 per question.

Laravel calculates the total, rounded percentage and pass status from the original quiz settings. Automatic marks are retained. Editing an approved draft clears its approval. All changes in a request succeed or fail together.

## Approving and publishing

Send only the version to each POST. Use the updated version from approval when publishing.

```json
{ "version": "<version from the most recent response>" }
```

The student result endpoint returns HTTP 202 without grades or feedback until publication. After publication, `GET /api/courses/{course}/ai-quizzes/{quiz}/attempts/{attempt}/result` returns HTTP 200 with the effective marks and overall and per-question `instructor_feedback`.

For an already published result, including an automatically released quiz, explicitly include `"confirm_published": true` in the PATCH after instructor confirmation. The correction is immediately visible and keeps the original publication time. The current schema retains the latest review and original automatic marks. It has no revision history. Previously issued certificates are unchanged.

## Errors

| HTTP | Meaning |
| --- | --- |
| 401 / 403 | Sign-in or active instructor permission required |
| 404 | Quiz, submitted attempt or question unavailable to this instructor |
| 409 | Stale version, unfinished grading, invalid state transition or missing confirmation of a live correction |
| 422 | Invalid fields, mark range, duplicate question, version format or feedback length |
