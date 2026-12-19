import { useEffect, useRef, useState } from "react";
import { ChevronDown, ChevronUp, RefreshCw } from "lucide-react";
import { Link } from "react-router-dom";
import { questionTypes, quizPath } from "../quizConfig";
import GradingOutcome from "./GradingOutcome";
import { getGrading, listAttempts, retryGrading } from "../api/quizzesApi";
import { errorMessage, useAIQuiz } from "../hooks/useAIQuiz";
import { LoadState, SectionTitle } from "./QuizUI";

const states = {
  submitted: "Submitted", expired: "Time expired", grading: "Grading",
  pending_review: "Awaiting review", completed: "Graded",
};

function RetryGrading({ quizId, row, requiresReview, onRefresh }) {
  const dialog = useRef(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  async function confirm() {
    if (busy) return;
    setBusy(true);
    try {
      await retryGrading(quizId, row.id);
      dialog.current?.close();
      onRefresh();
    } catch (err) {
      setError(err.response?.status === 409
        ? "This attempt is already active or graded. Close this window and refresh the list."
        : errorMessage(err));
      setBusy(false);
    }
  }

  return <>
    <button className="q-btn primary small" onClick={() => {
      setError("");
      dialog.current.showModal();
    }}>Retry grading</button>
    <dialog className="q-dialog" ref={dialog} role="alertdialog" aria-labelledby={"retry-title-" + row.id}
      aria-describedby={"retry-info-" + row.id} onCancel={event => { if (busy) event.preventDefault(); }}>
      <h2 id={"retry-title-" + row.id}>Retry grading?</h2>
      <p id={"retry-info-" + row.id}>Resume automatic grading for {row.student_name || "this student"}, attempt {row.attempt_number}.
        {" "}{requiresReview ? "The result will wait for instructor review." : "The result will publish automatically unless a question needs manual grading."}</p>
      {error && <div className="q-alert" role="alert">{error}</div>}
      <div className="q-actions">
        <button className="q-btn" disabled={busy} onClick={() => dialog.current.close()}>Cancel</button>
        <button className="q-btn primary" disabled={busy} onClick={confirm}>{busy ? "Queuing…" : "Confirm retry"}</button>
      </div>
    </dialog>
  </>;
}

function AttemptRow({ quizId, row }) {
  const [open, setOpen] = useState(false);
  const [revision, setRevision] = useState(0);
  const [result, setResult] = useState(null);
  const { data, error, checking } = result || {};
  const Toggle = open ? ChevronUp : ChevronDown;
  const panelId = "grading-" + row.id;
  const current = data ?? row;
  const missing = data?.unmarked_question_ids?.length ?? 0;
  const status = data?.can_retry ? "Needs attention" : current.published_at ? "Published"
    : current.reviewed_at ? "Approved" : missing ? "Manual grading" : states[current.status];

  useEffect(() => {
    if (!open) return;
    const controller = new AbortController();
    const until = Date.now() + 90000;
    let timer;
    async function check() {
      try {
        const next = await getGrading(quizId, row.id, controller.signal);
        if (controller.signal.aborted) return;
        const polling = !next.can_retry && Date.now() < until && ["submitted", "expired", "grading"].includes(next.status);
        setResult({ data: next, checking: polling });
        if (polling) timer = setTimeout(check, 5000);
      } catch (err) {
        if (!controller.signal.aborted) setResult({ error: errorMessage(err) });
      }
    }
    check();
    return () => {
      controller.abort();
      clearTimeout(timer);
    };
  }, [open, quizId, row.id, revision]);

  function refresh() {
    setResult(null);
    setRevision(n => n + 1);
  }

  return <li>
    <button className="q-attempt-toggle" aria-expanded={open} aria-controls={panelId}
      onClick={() => { if (!open) setResult(null); setOpen(!open); }}>
      <span><strong dir="auto">{row.student_name || "Former student"}</strong>
        <small>Attempt {row.attempt_number} · {new Date(row.submitted_at).toLocaleString()}</small>
      </span>
      <span className={data?.can_retry || missing ? "q-blocked" : ""}>{status}</span>
      <Toggle size={18} aria-hidden="true" />
    </button>
    <div className="q-grades" id={panelId} hidden={!open}>
      {open && <LoadState request={{ error, loading: !result, retry: refresh }} />}
      {open && data && <>
        <div className="q-grade-summary">
          <strong role="status">{data.score != null
            ? (data.passed ? "Passed" : "Did not pass") + " · " + data.score + "% · " + Number(data.earned_marks) + " / " + data.total_marks + " marks"
            : missing ? missing + (missing === 1 ? " question needs a mark" : " questions need marks")
            : data.can_retry ? "Grading paused" : checking ? "Grading in progress" : "Check again for updates"}</strong>
          <div className="q-actions">
            {data.can_retry
              ? <RetryGrading quizId={quizId} row={row} requiresReview={data.requires_review} onRefresh={refresh} />
              : !checking && !data.published_at && <button className="q-btn small" onClick={refresh}>Check status</button>}
            <Link className={"q-btn small" + (data.can_retry ? "" : " primary")}
              to={quizPath + "/" + quizId + "/attempts/" + row.id + "/review"}>Review answers</Link>
          </div>
        </div>
        <ol>{data.questions.map(q => <li key={q.id}>
          <span>{q.order}. {questionTypes[q.type]}</span>
          <div>{q.override_marks != null && q.auto_marks != null ? "Mark adjusted"
            : <GradingOutcome grading={q.grading} needsMark={q.needs_manual_mark} />}</div>
          <strong>{(q.earned_marks ?? q.auto_marks) == null ? "—" : Number(q.earned_marks ?? q.auto_marks)} / {Number(q.marks)}</strong>
        </li>)}</ol>
      </>}
    </div>
  </li>;
}

export default function QuizGrading({ quizId }) {
  const [page, setPage] = useState(1);
  const request = useAIQuiz(listAttempts, quizId + ":" + page);
  const list = request.data;

  return <section className="q-panel q-attempts">
    <div className="q-grade-summary">
      <SectionTitle icon="list">Student attempts{list ? " (" + list.total + ")" : ""}</SectionTitle>
      <button className="q-btn small" onClick={request.retry} disabled={request.loading}>
        <RefreshCw size={15} aria-hidden="true" /> Refresh
      </button>
    </div>
    <LoadState request={request} />
    {list && (list.data.length === 0
      ? <p>No submissions yet. Grading details will appear here after students submit.</p>
      : <ul>{list.data.map(row => <AttemptRow key={row.id} quizId={quizId} row={row} />)}</ul>)}
    {list?.last_page > 1 && <div className="q-page">
      <button className="q-btn small" disabled={page === 1} onClick={() => setPage(page - 1)}>Previous</button>
      <span>{page} / {list.last_page}</span>
      <button className="q-btn small" disabled={page === list.last_page} onClick={() => setPage(page + 1)}>Next</button>
    </div>}
  </section>;
}
