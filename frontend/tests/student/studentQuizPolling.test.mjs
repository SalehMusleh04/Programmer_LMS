import test from "node:test";
import assert from "node:assert/strict";
import { shouldPollAttempt } from "../../src/features/Student/studentQuizPolling.js";

test("preparation continues polling only while the attempt is generating", () => {
  assert.equal(shouldPollAttempt("generating"), true);
  for (const terminal of ["in_progress", "failed", "submitted", "grading", "completed", "expired"]) {
    assert.equal(shouldPollAttempt(terminal), false, `${terminal} must stop preparation polling`);
  }
});
