import test from "node:test";
import assert from "node:assert/strict";
import { createDraft, draftChanges } from "../../src/features/Instructor/reviewDraft.js";

const review = {
  instructor_feedback: "First draft",
  questions: [
    { id: 31, marks: "2.00", auto_marks: "1.00", override_marks: "1.50", grading: { state: "graded" } },
    { id: 45, marks: "3.25", auto_marks: null, override_marks: null, grading: { state: "manual_review" } },
  ],
};

test("a saved review starts clean and identifies missing manual marks", () => {
  const draft = createDraft(review);
  draft.questions[31].mark = "1.50";
  const changes = draftChanges(review, draft);
  assert.equal(changes.dirty, false);
  assert.deepEqual(changes.missing, [45]);
  assert.deepEqual(changes.payload, {});
});

test("restoring an automatic mark sends null and a manual zero remains explicit", () => {
  const draft = createDraft(review);
  draft.questions[31].mark = "";
  draft.questions[45].mark = "0";
  const changes = draftChanges(review, draft);
  assert.deepEqual(changes.missing, []);
  assert.deepEqual(changes.payload.questions, [
    { question_id: 31, override_marks: null },
    { question_id: 45, override_marks: "0" },
  ]);
});

test("only edited feedback is submitted and whitespace clears it", () => {
  const draft = createDraft(review);
  draft.feedback = " ";
  draft.questions[31].feedback = "Check this case";
  assert.deepEqual(draftChanges(review, draft).payload, {
    instructor_feedback: null,
    questions: [{ question_id: 31, instructor_feedback: "Check this case" }],
  });
});

test("marks must be nonnegative, within the maximum and have at most two decimal places", () => {
  const draft = createDraft(review);
  for (const mark of ["-1", "3.26", "2.345", "1e0", "abc"]) {
    draft.questions[45].mark = mark;
    const changes = draftChanges(review, draft);
    assert.ok(changes.errors[45]);
    assert.ok(changes.invalid);
  }
  draft.questions[45].mark = "3.25";
  assert.equal(draftChanges(review, draft).invalid, false);
});

test("a published manual mark cannot be removed", () => {
  const published = { ...review, published_at: "2026-12-18", questions: [{ ...review.questions[1], override_marks: "1" }] };
  const draft = createDraft(published);
  draft.questions[45].mark = "";
  assert.equal(draftChanges(published, draft).invalid, true);
});
