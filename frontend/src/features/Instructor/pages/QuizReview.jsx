import { useEffect, useRef, useState } from "react";
import { Navigate, useParams } from "react-router-dom";
import { ClipboardCheck, Save, Send } from "lucide-react";
import { approveReview, getReview, publishReview, saveReview } from "../api/quizzesApi";
import { LoadState, QuizBack } from "../components/QuizUI";
import ReviewQuestion from "../components/ReviewQuestion";
import { errorMessage, useAIQuiz } from "../hooks/useAIQuiz";
import { quizPath } from "../quizConfig";
import { createDraft, draftChanges, markText } from "../reviewDraft";
import "../styles/quizReview.css";

function loadReview(key, signal) {
  const [quiz, attempt] = key.split(":");
  return getReview(quiz, attempt, signal);
}

const date = value => new Date(value).toLocaleString(undefined, { dateStyle: "medium", timeStyle: "short" });

function useLeaveWarning(active) {
  useEffect(() => {
    if (!active) return;
    function unload(event) {
      event.preventDefault();
      event.returnValue = true;
    }
    function follow(event) {
      if (!event.target.closest("a[href]") || event.ctrlKey || event.metaKey || event.shiftKey) return;
      if (!window.confirm("Leave the review and discard unsaved changes?")) {
        event.preventDefault();
        event.stopPropagation();
      }
    }
    window.addEventListener("beforeunload", unload);
    document.addEventListener("click", follow, true);
    return () => {
      window.removeEventListener("beforeunload", unload);
      document.removeEventListener("click", follow, true);
    };
  }, [active]);
}

function QuestionMap({ questions, changes, index, select }) {
  const remaining = changes.missing.length;
  return <nav aria-label="Review questions" className="qr-map">
    <div className="qr-row">
      <h2>Questions</h2>
      {remaining > 0 && <button className="qr-text" onClick={() => {
        const next = questions.findIndex((q, i) => i > index && changes.missing.includes(q.id));
        select(next < 0 ? questions.findIndex(q => changes.missing.includes(q.id)) : next);
      }}>Next unmarked ({remaining})</button>}
    </div>
    <div className="qr-grid">{questions.map((q, i) => {
      const issue = changes.errors[q.id] ? "Invalid mark" : changes.missing.includes(q.id) ? "Needs a mark" : "";
      const changed = changes.payload.questions?.some(item => item.question_id === q.id);
      const label = issue || (changed ? "Edited" : q.override_marks != null ? "Instructor mark" : "");
      return <button key={q.id} onClick={() => select(i)} aria-current={index === i ? "step" : undefined}
        aria-label={"Question " + q.order + (label ? ", " + label : "")} data-issue={Boolean(issue)} data-edited={changed}>
        {q.order}{issue ? <sup aria-hidden="true">!</sup> : changed && <sup aria-hidden="true">•</sup>}
      </button>;
    })}</div>
    {(remaining > 0 || changes.invalid) && <p className="qr-caption">! Check the mark before approval.</p>}
  </nav>;
}

function ReviewEditor({ initial, reload }) {
  const [review, setReview] = useState(initial);
  const [draft, setDraft] = useState(() => createDraft(initial));
  const [index, setIndex] = useState(() => Math.max(0, initial.questions.findIndex(q => q.needs_manual_mark)));
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState("");
  const [error, setError] = useState(null);
  const [action, setAction] = useState("");
  const dialog = useRef(null);
  const heading = useRef(null);
  const feedback = useRef(null);
  const { quiz, questions, published_at: published, reviewed_at: approved } = review;
  const current = questions[index];
  const changes = draftChanges(review, draft);
  const editing = review.can_edit && !busy;
  const canSave = editing && changes.dirty && !changes.invalid && !error?.stale;
  const savedScore = review.score != null;
  useLeaveWarning(changes.dirty || busy);

  const actions = {
    approve: ["Approve review", "The student’s result will stay hidden until you publish it.", "Review approved. The result is still private."],
    publish: ["Publish result", "The student will immediately see the score, question marks and your feedback.", "Result published. The student can now view it."],
    correct: ["Apply correction", "This published result will change immediately for the student. Previously issued certificates stay unchanged.", "Published result updated."],
    reload: ["Discard changes", "Your local edits will be discarded and the latest saved review will load."],
    save: ["Save changes", "", "Changes saved."],
  };

  function select(i) {
    setIndex(i);
    requestAnimationFrame(() => {
      heading.current?.focus({ preventScroll: true });
      heading.current?.scrollIntoView({ block: "start" });
    });
  }

  function edit(next) {
    setDraft(next);
    setNotice("");
    if (!error?.stale) setError(null);
  }

  function confirm(next) {
    setAction(next);
    dialog.current.showModal();
  }

  async function submit(next) {
    if (busy) return;
    if (next === "reload") {
      dialog.current.close();
      reload();
      return;
    }
    setBusy(true);
    setError(null);
    setNotice("");
    try {
      const { quiz_id, id, version } = review;
      let updated;
      if (next === "approve") updated = await approveReview(quiz_id, id, version);
      else if (next === "publish") updated = await publishReview(quiz_id, id, version);
      else updated = await saveReview(quiz_id, id, {
        version, ...changes.payload, ...(next === "correct" ? { confirm_published: true } : {}),
      });
      setReview(updated);
      setDraft(createDraft(updated));
      setNotice(actions[next][2]);
    } catch (err) {
      const stale = err.response?.status === 409 || !err.response;
      setError({ stale, message: !err.response
        ? "Could not confirm the change. Reload to check the latest saved review."
        : errorMessage(err) || "The review changed. Reload to continue." });
    } finally {
      setBusy(false);
      dialog.current?.close();
      requestAnimationFrame(() => feedback.current?.focus({ preventScroll: true }));
    }
  }

  const state = published ? "Published" : approved ? "Approved" : review.can_edit ? "Awaiting review" : "Read only";
  return <div className="qr-page">
    <div className="qr-row qr-title">
      <div><h1 dir="auto">{quiz.title}</h1>
        <p><strong dir="auto">{review.student_name || "Former student"}</strong> · Attempt {review.attempt_number} · Submitted {date(review.submitted_at)}</p>
      </div>
      <div className="q-actions">
        <span className="qr-label" data-waiting={!approved && !published}>{state}</span>
        <button className="qr-text qr-jump" onClick={() => document.getElementById("review-summary").focus()}>
          Questions &amp; actions
        </button>
      </div>
    </div>
    <div className="qr-layout">
      {current && <ReviewQuestion key={current.id} question={current} language={quiz.programming_language}
        heading={heading} index={index} count={questions.length} select={select} editable={editing}
        draft={draft.questions[current.id]} error={changes.errors[current.id]}
        change={fields => edit({ ...draft, questions: { ...draft.questions, [current.id]: { ...draft.questions[current.id], ...fields } } })} />}
      <aside className="q-panel qr-sidebar" aria-label="Review summary" tabIndex={-1} id="review-summary">
        <div className="qr-score">
          <div className="qr-row"><h2>{changes.dirty ? "Last saved score" : "Attempt score"}</h2>
            {savedScore && <strong>{review.passed ? "Passed" : "Did not pass"}</strong>}
          </div>
          <div>{savedScore ? <><b>{review.score}%</b> {markText(review.earned_marks)} / {quiz.total_marks} marks</>
            : <b className="qr-pending">{review.can_edit ? "Marks pending" : "Grading pending"}</b>}</div>
          <small>{quiz.pass_score}% to pass{!savedScore && " · " + quiz.total_marks + " marks"}</small>
        </div>
        <QuestionMap questions={questions} changes={changes} index={index} select={select} />
        <div className="qr-controls">
          <label htmlFor="overall-feedback">Overall feedback</label>
          <textarea id="overall-feedback" rows={3} dir="auto" maxLength={5000} disabled={!editing}
            value={draft.feedback} placeholder="What should the student work on next?"
            onChange={e => edit({ ...draft, feedback: e.target.value })} />
          <p className="qr-caption">{published ? "Published " + date(published) + ". Corrections are visible immediately."
            : !review.can_edit ? "Wait for grading to finish. If paused, retry grading from quiz details."
            : approved ? "Approved " + date(approved) + ". Saving edits will clear approval."
            : "Feedback stays private until you publish the result."}</p>
          <div ref={feedback} tabIndex={-1}>
            {notice && <p className="q-notice" role="status">{notice}</p>}
            {error && <p className="q-alert" role="alert">{error.message}</p>}
            {changes.invalid && <button className="qr-text qr-error" onClick={() => select(questions.findIndex(q => changes.errors[q.id]))}>Fix invalid marks</button>}
          </div>
          {changes.dirty && <strong role="status">Unsaved changes</strong>}
          {review.can_edit && <button className={"q-btn" + (changes.dirty ? " primary" : "")}
            disabled={!canSave} onClick={() => published ? confirm("correct") : submit("save")}>
            <Save size={16} aria-hidden="true" />{busy ? "Saving…" : published ? "Apply correction" : "Save changes"}
          </button>}
          {review.can_approve && <button className="q-btn primary" disabled={busy || changes.dirty || error?.stale} onClick={() => confirm("approve")}>
            <ClipboardCheck size={17} aria-hidden="true" /> Approve review
          </button>}
          {review.can_publish && <button className="q-btn primary" disabled={busy || changes.dirty || error?.stale} onClick={() => confirm("publish")}>
            <Send size={16} aria-hidden="true" /> Publish result
          </button>}
          {(error?.stale || !review.can_edit || changes.dirty) && <button className="qr-text" disabled={busy}
            onClick={() => changes.dirty ? confirm("reload") : reload()}>{changes.dirty ? "Discard changes" : "Reload review"}</button>}
        </div>
      </aside>
    </div>
    <dialog ref={dialog} className="q-dialog" role="alertdialog" aria-labelledby="review-action" aria-describedby="review-impact"
      onCancel={e => { if (busy) e.preventDefault(); }}>
      <h2 id="review-action">{actions[action]?.[0]}?</h2>
      <p id="review-impact"><strong>{review.student_name || "Former student"} · Attempt {review.attempt_number}
        {["approve", "publish"].includes(action) && " · " + review.score + "%"}</strong><br />{actions[action]?.[1]}</p>
      <div className="q-actions">
        <button className="q-btn" disabled={busy} onClick={() => dialog.current.close()}>Cancel</button>
        <button className={"q-btn " + (action === "reload" ? "danger" : "primary")} disabled={busy} onClick={() => submit(action)}>
          {busy ? "Working…" : actions[action]?.[0]}
        </button>
      </div>
    </dialog>
  </div>;
}

export default function QuizReview() {
  const { quizId, attemptId } = useParams();
  const key = [quizId, attemptId].every(id => /^[1-9]\d*$/.test(id)) ? quizId + ":" + attemptId : null;
  const request = useAIQuiz(loadReview, key);
  if (!key) return <Navigate replace to={quizPath} />;
  return <>
    <QuizBack id={quizId} />
    <LoadState request={request} />
    {request.data && <ReviewEditor key={key} initial={request.data} reload={request.retry} />}
  </>;
}
