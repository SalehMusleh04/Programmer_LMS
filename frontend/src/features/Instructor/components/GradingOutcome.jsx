const reasons = {
  invalid_answer_key: "Answer key needs review",
  invalid_tests: "Test cases need review",
  invalid_template: "Code template needs review",
  reference_failed: "Reference solution failed validation",
  unsupported_language: "Language not supported by the runner",
  judge_timeout: "Code runner timed out",
  judge_configuration: "Check the code runner configuration",
  judge_not_configured: "Code runner not configured",
};
const outcomes = {
  correct: "Correct", incorrect: "Incorrect", unanswered: "Unanswered",
  passed: "Passed", wrong_output: "Wrong output", time_limit: "Time limit",
  compile_error: "Compilation error", runtime_error: "Runtime error",
};

export default function GradingOutcome({ grading, needsMark }) {
  if (grading.state === "manual_review") return needsMark
    ? <span className="q-blocked">Manual mark needed</span> : "Manually graded";
  if (grading.state === "blocked") return <span className="q-blocked">{reasons[grading.reason] || "Code runner unavailable"}</span>;
  if (grading.state === "running") return "Running tests";
  if (grading.outcome !== "tested") return outcomes[grading.outcome] || "Waiting";
  return <div>{grading.passed} of {grading.total} tests passed
    <small>{grading.cases.map((item, i) => "Test " + (i + 1) + " · " + outcomes[item]).join(" / ")}</small>
  </div>;
}
