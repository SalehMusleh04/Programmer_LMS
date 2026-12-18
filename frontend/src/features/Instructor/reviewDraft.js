export const markText = value => value == null ? "" : String(Number(value));

export function createDraft(review) {
  return {
    feedback: review.instructor_feedback ?? "",
    questions: Object.fromEntries(review.questions.map(q => [q.id, {
      mark: markText(q.override_marks), feedback: q.instructor_feedback ?? "",
    }])),
  };
}

function markError(review, q, mark) {
  if (!mark) {
    return review.published_at && q.auto_marks == null ? "Keep a mark on this published question." : "";
  }
  if (!/^(?:\d+|\d*\.\d{1,2})$/.test(mark) || Number(mark) > Number(q.marks)) {
    return "Enter 0 to " + markText(q.marks) + " with up to two decimal places.";
  }
  return "";
}

// Empty restores automatic grading, while an explicit zero is a real mark.
export function draftChanges(review, draft) {
  const errors = {};
  const missing = [];
  const edits = [];
  for (const q of review.questions) {
    const { mark, feedback } = draft.questions[q.id];
    const error = markError(review, q, mark);
    if (error) errors[q.id] = error;
    if (q.grading.state === "manual_review" && (!mark || error)) missing.push(q.id);
    const item = { question_id: q.id };
    if (markText(q.override_marks) !== (mark ? markText(mark) : "")) item.override_marks = mark || null;
    if (feedback !== (q.instructor_feedback ?? "")) item.instructor_feedback = feedback.trim() || null;
    if (Object.keys(item).length > 1) edits.push(item);
  }
  const payload = {};
  if (edits.length) payload.questions = edits;
  if (draft.feedback !== (review.instructor_feedback ?? "")) payload.instructor_feedback = draft.feedback.trim() || null;
  const invalid = Object.keys(errors).length > 0;
  return { errors, missing, payload, invalid, dirty: invalid || Object.keys(payload).length > 0 };
}
