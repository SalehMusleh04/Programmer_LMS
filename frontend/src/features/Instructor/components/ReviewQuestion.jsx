import { Check, ChevronLeft, ChevronRight, RotateCcw, TriangleAlert } from "lucide-react";
import { questionTypes } from "../quizConfig";
import { markText } from "../reviewDraft";
import GradingOutcome from "./GradingOutcome";

function Code({ children }) {
  return <pre dir="ltr" tabIndex={0}><code>{children}</code></pre>;
}

function StudentAnswer({ question: q }) {
  const answer = q.student_answer;
  if (q.type === "mcq") return <>
    {answer == null && <p>No response submitted.</p>}
    <ol className="qr-options">{q.options.map((option, i) =>
      <li key={i} data-selected={i === answer}>
        <b>{String.fromCharCode(65 + i)}</b><span dir="auto">{option}</span>
        {i === answer && <span><Check size={15} aria-hidden="true" /> Selected</span>}
      </li>)}</ol>
  </>;
  if (answer == null) return <p>No response submitted.</p>;
  if (q.type === "true_false") return <strong>{answer ? "True" : "False"}</strong>;
  if (q.type === "arrange_blocks") return <ol className="qr-blocks">
    {answer.map(i => <li key={i}><Code>{q.options[i]}</Code></li>)}
  </ol>;
  return <Code>{answer}</Code>;
}

export default function ReviewQuestion({ question: q, language, index, count, select, draft, change, error, editable, heading }) {
  const manual = q.grading.state === "manual_review";
  const automatic = markText(q.auto_marks);
  const scored = draft.mark || automatic;
  return <section className="q-panel qr-question" aria-labelledby="question-heading">
    <div className="qr-row qr-question-head">
      <h2 ref={heading} tabIndex={-1} id="question-heading">Question {q.order} <span>of {count}</span></h2>
      <span className="qr-label">{questionTypes[q.type]}</span>
    </div>
    <div className="qr-body">
      <p className="qr-prompt" dir="auto">{q.question_text}</p>
      {q.starter_code && <>
        <h3>{q.type === "predict_output" ? "Code shown" : "Starter code"}{language && " · " + language}</h3>
        <Code>{q.starter_code}</Code>
      </>}
      <h3>{q.type === "fill_code" ? "Student’s answer for the blank" : q.type === "arrange_blocks" ? "Submitted order" : "Student answer"}</h3>
      <StudentAnswer question={q} />
    </div>
    <div className="qr-marking">
      {manual && <div className="qr-warning">
        <TriangleAlert size={18} aria-hidden="true" />
        <div><strong>{q.needs_manual_mark ? "Manual grading required" : "Manually graded"}</strong>
          <p>The reference output disagreed with the test cases. Use the question and the submitted answer to assign a mark.</p>
        </div>
      </div>}
      <div className="qr-evaluation">
        <div><h3>Automatic grading</h3>
          {manual ? <p>No automatic mark</p> : <>
            <strong>{automatic || "—"} / {markText(q.marks)}</strong>
            <div className="qr-outcome"><GradingOutcome grading={q.grading} /></div>
          </>}
        </div>
        <div>
          <label htmlFor="question-mark">{manual ? "Manual mark" : "Override mark"}</label>
          <div className="qr-mark">
            <input id="question-mark" inputMode="decimal" autoComplete="off" maxLength={12}
              value={draft.mark} disabled={!editable} placeholder={automatic || "—"}
              onChange={e => change({ mark: e.target.value })}
              aria-invalid={Boolean(error)} aria-describedby={error ? "mark-limit mark-error" : "mark-limit"} />
            <span id="mark-limit">/ {markText(q.marks)}</span>
          </div>
          {editable && !manual && automatic && (draft.mark || q.override_marks != null) &&
            <button className="qr-text" disabled={!draft.mark} onClick={() => change({ mark: "" })}>
              <RotateCcw size={14} aria-hidden="true" />{draft.mark ? "Restore automatic" : "Restoring on save"}
            </button>}
          {error && <p className="qr-error" id="mark-error" role="alert">{error}</p>}
        </div>
        <div className="qr-effective"><h3>Final mark</h3>
          <strong>{error || !scored ? "—" : markText(scored)} / {markText(q.marks)}</strong>
        </div>
      </div>
      <label htmlFor="question-feedback">Question feedback</label>
      <textarea id="question-feedback" rows={3} maxLength={2000} dir="auto" disabled={!editable}
        placeholder="Explain the mark or suggest an improvement…" value={draft.feedback}
        onChange={e => change({ feedback: e.target.value })} />
    </div>
    <div className="qr-row qr-pagination">
      <button className="q-btn small" disabled={index === 0} onClick={() => select(index - 1)}>
        <ChevronLeft size={16} aria-hidden="true" /> Previous
      </button>
      <button className="q-btn small" disabled={index === count - 1} onClick={() => select(index + 1)}>
        Next <ChevronRight size={16} aria-hidden="true" />
      </button>
    </div>
  </section>;
}
