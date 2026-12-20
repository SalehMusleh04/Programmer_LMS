import { useCallback, useEffect, useState } from "react";
import { Link, useParams } from "react-router-dom";
import { beginCourseRevision, fetchSubmissionHistory, fetchSubmissionReadiness, submitCourseForApproval } from "../api/submissionsApi";
import "../styles/courses.css";

export default function SubmitForApproval() {
  const { courseId } = useParams();
  const [refresh, setRefresh] = useState(0);
  const [data, setData] = useState(null);
  const [history, setHistory] = useState([]);
  const [busy, setBusy] = useState(false);
  const [state, setState] = useState({ loading: true, error: "", message: "" });

  const load = useCallback(async (signal) => {
    try {
      const [readiness, submissions] = await Promise.all([
        fetchSubmissionReadiness(courseId, signal),
        fetchSubmissionHistory(courseId, signal),
      ]);
      if (!signal.aborted) {
        setData(readiness);
        setHistory(Array.isArray(submissions?.submissions) ? submissions.submissions : []);
        setState((current) => ({ ...current, loading: false, error: "" }));
      }
    } catch (error) {
      if (!signal.aborted) setState((current) => ({ ...current, loading: false, error: error.response?.data?.message || "Could not load course approval status." }));
    }
  }, [courseId]);

  useEffect(() => {
    const controller = new AbortController();
    Promise.resolve().then(() => load(controller.signal));
    return () => controller.abort();
  }, [load, refresh]);

  async function submit() {
    if (busy || !data?.readiness.ready || !data.approval_supported) return;
    setBusy(true);
    setState((current) => ({ ...current, error: "", message: "" }));
    try {
      const result = await submitCourseForApproval(courseId);
      setState((current) => ({ ...current, message: result.message }));
      setRefresh((value) => value + 1);
    } catch (error) {
      const response = error.response?.data;
      setState((current) => ({ ...current, error: response?.message || "Course submission failed." }));
      if (response?.readiness) setData((current) => ({ ...current, readiness: response.readiness }));
    } finally {
      setBusy(false);
    }
  }

  async function beginRevision() {
    if (busy || !data?.can_start_revision) return;
    setBusy(true);
    setState((current) => ({ ...current, error: "", message: "" }));
    try {
      const result = await beginCourseRevision(courseId);
      setState((current) => ({ ...current, message: result.message }));
      setRefresh((value) => value + 1);
    } catch (error) {
      setState((current) => ({ ...current, error: error.response?.data?.message || "Could not create the revision workspace." }));
    } finally {
      setBusy(false);
    }
  }

  if (state.loading && !data) return <div className="instructor-state">Loading readiness and review history…</div>;
  if (!data && state.error) return <div className="instructor-state error" role="alert">{state.error} <button onClick={() => setRefresh((value) => value + 1)}>Retry</button></div>;

  const latest = history[0];
  const latestStatus = typeof latest?.status === "string" ? latest.status : "";
  const pending = latestStatus === "pending";
  const canSubmit = data?.approval_supported && data?.readiness.ready && !pending;

  return <div className="instructor-page">
    <header className="page-heading"><div>
      <Link to={`/instructor/courses/${courseId}/edit`}>← Course details</Link>
      <small>COURSE REVIEW</small>
      <h1>Submit for approval</h1>
      <p>{data.course.title} · Current course state: {data.course.status}</p>
    </div></header>

    {state.error && <div className="instructor-state error" role="alert">{state.error}</div>}
    {state.message && <div className="instructor-state" role="status">{state.message}</div>}

    {!data.approval_supported && <section className="instructor-panel" role="status"><h2>{data.can_start_revision ? "Published course is protected" : "Review is in progress"}</h2><p>{data.revision_message || "The submitted revision is locked until the administrator records a decision. The currently approved version remains live."}</p>{data.can_start_revision && <button className="primary-action" disabled={busy} onClick={beginRevision}>{busy ? "Preparing…" : "Create or resume revision"}</button>}</section>}

    {latest && <section className="instructor-panel">
      <h2>Current review status</h2>
      <p><strong>{pending ? "Pending review" : latestStatus ? latestStatus[0].toUpperCase() + latestStatus.slice(1) : "Status unavailable"}</strong> · Submission {latest.revision_number ?? "—"} · Sent {latest.submitted_at ? new Date(latest.submitted_at).toLocaleString() : "Date unavailable"}</p>
      {pending && <p>Your course is locked while the administrator reviews this submission.</p>}
      {latest.status === "rejected" && <div role="alert"><h3>Administrator feedback</h3><p>{latest.rejection_reason}</p><p>Correct the course, then submit it again. Earlier review decisions remain in history.</p></div>}
      {latest.status === "approved" && <p>This course is published. Direct edits are disabled to preserve learner progress.</p>}
    </section>}

    {data.approval_supported && <section className="instructor-panel">
      <h2>Readiness checklist</h2>
      {data.course.revision_version && <p>Revision {data.course.revision_version} · {data.course.revision_status}. <Link to={`/instructor/courses/${courseId}/edit`}>Edit revision details</Link></p>}
      <p>{data.readiness.ready ? "All required checks passed." : "Complete the listed requirements before submitting."}</p>
      <ul className="approval-checklist">{data.readiness.checks.map((check) => <li key={check.key} aria-label={`${check.label}: ${check.passed ? "passed" : "needs attention"}`}><span aria-hidden="true">{check.passed ? "✓" : "!"}</span><div><strong>{check.label}</strong>{check.message && <p>{check.message}</p>}</div></li>)}</ul>
      {!!data.readiness.warnings.length && <div><h3>Optional feature notices</h3><ul>{data.readiness.warnings.map((warning) => <li key={warning}>{warning}</li>)}</ul></div>}
      <button className="primary-action" disabled={!canSubmit || busy} onClick={submit}>{busy ? "Submitting…" : pending ? "Awaiting review" : latest?.status === "rejected" ? "Resubmit course" : "Submit for review"}</button>
    </section>}

    <section className="instructor-panel"><h2>Approval history</h2>{history.length ? <ol>{history.map((submission) => <li key={submission.id}><strong>Submission {submission.revision_number}: {submission.status}</strong><p>Submitted {new Date(submission.submitted_at).toLocaleString()}{submission.reviewed_at ? ` · Reviewed ${new Date(submission.reviewed_at).toLocaleString()}` : ""}</p>{submission.rejection_reason && <p>{submission.rejection_reason}</p>}<small>Content fingerprint: {submission.snapshot_hash}</small></li>)}</ol> : <p className="empty-state">No review submissions yet.</p>}</section>
  </div>;
}
