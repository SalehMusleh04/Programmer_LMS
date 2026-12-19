import { useEffect, useState } from "react";
import { Link, useParams, useSearchParams } from "react-router-dom";
import { approveCourseSubmission, downloadSubmissionResource, fetchCourseSubmission, fetchCourseSubmissions, rejectCourseSubmission } from "../api/courseSubmissionsApi";
import "../styles/admin-course-submissions.css";

export default function AdminCourseSubmissions() {
  const { submissionId } = useParams();
  return submissionId ? <SubmissionReview key={submissionId} submissionId={submissionId} /> : <SubmissionList />;
}

function SubmissionList() {
  const [params, setParams] = useSearchParams({ status: "pending" });
  const [page, setPage] = useState(null);
  const [state, setState] = useState({ loading: true, error: "" });

  useEffect(() => {
    const controller = new AbortController();
    const query = Object.fromEntries(params);
    fetchCourseSubmissions(query, controller.signal)
      .then((data) => { if (!controller.signal.aborted) { setPage(data); setState({ loading: false, error: "" }); } })
      .catch((error) => { if (!controller.signal.aborted) setState({ loading: false, error: error.response?.data?.message || "Could not load course submissions." }); });
    return () => controller.abort();
  }, [params]);

  function change(name, value) {
    const next = new URLSearchParams(params);
    if (value) next.set(name, value); else next.delete(name);
    next.delete("page");
    setParams(next);
  }

  return <section className="admin-course-submissions">
    <header><div><p className="review-eyebrow">CONTENT MANAGEMENT</p><h1>Course submissions</h1><p>Review course content and record an approval decision.</p></div></header>
    <label>Status <select value={params.get("status") || ""} onChange={(event) => change("status", event.target.value)}><option value="pending">Pending review</option><option value="approved">Approved</option><option value="rejected">Rejected</option><option value="">All submissions</option></select></label>
    {state.loading && <p role="status">Loading submissions…</p>}
    {state.error && <p className="review-error" role="alert">{state.error}<button onClick={() => setParams(new URLSearchParams(params))}>Retry</button></p>}
    {page && <>
      <div className="review-table-wrap"><table><thead><tr><th>Course</th><th>Instructor</th><th>Revision</th><th>Course state</th><th>Submitted</th><th>Review</th></tr></thead><tbody>{page.data.map((item) => <tr key={item.id}><td><Link to={`/admin/course-submissions/${item.id}`}>{item.course.title}</Link></td><td>{item.instructor.name}</td><td>{item.revision_number}</td><td>{item.course.status}</td><td>{new Date(item.submitted_at).toLocaleString()}</td><td>{item.status}</td></tr>)}</tbody></table></div>
      {!page.data.length && <p>No submissions match this status.</p>}
      <div className="review-pagination"><button disabled={!page.prev_page_url} onClick={() => change("page", page.current_page - 1)}>Previous</button><span>Page {page.current_page} of {page.last_page || 1} · {page.total} submissions</span><button disabled={!page.next_page_url} onClick={() => change("page", page.current_page + 1)}>Next</button></div>
    </>}
  </section>;
}

function SubmissionReview({ submissionId }) {
  const [record, setRecord] = useState(null);
  const [reason, setReason] = useState("");
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");
  const [reload, setReload] = useState(0);

  useEffect(() => {
    const controller = new AbortController();
    fetchCourseSubmission(submissionId, controller.signal)
      .then((data) => { if (!controller.signal.aborted) { setRecord(data); setError(""); } })
      .catch((requestError) => { if (!controller.signal.aborted) setError(requestError.response?.data?.message || "Could not load this submission."); });
    return () => controller.abort();
  }, [submissionId, reload]);

  async function decide(action) {
    if (busy) return;
    if (action === "reject" && reason.trim().length < 5) {
      setError("Enter a rejection reason with at least 5 characters.");
      return;
    }
    setBusy(true); setError(""); setMessage("");
    try {
      const response = action === "approve"
        ? await approveCourseSubmission(submissionId)
        : await rejectCourseSubmission(submissionId, reason.trim());
      setMessage(response.message);
      setReload((value) => value + 1);
    } catch (requestError) {
      setError(requestError.response?.data?.message || "The review decision could not be saved.");
    } finally { setBusy(false); }
  }

  if (!record) return <section className="admin-course-submissions"><p role={error ? "alert" : "status"}>{error || "Loading submission…"}</p>{error && <button onClick={() => setReload((value) => value + 1)}>Retry</button>}</section>;
  const { submission, snapshot, resources } = record;
  const course = snapshot.course;
  const optional = snapshot.optional_content || {};

  return <section className="admin-course-submissions">
    <Link to="/admin/course-submissions">← Submission list</Link>
    <header><div><p className="review-eyebrow">SUBMISSION {submission.revision_number} · {submission.status.toUpperCase()}</p><h1>{course.title}</h1><p>Submitted by {record.instructor?.name} on {new Date(submission.submitted_at).toLocaleString()}</p></div></header>
    {message && <p role="status">{message}</p>}{error && <p className="review-error" role="alert">{error}</p>}

    {record.current_version && <section className="review-panel"><h2>Published version → proposed version {record.revision?.version_number}</h2><div className="review-version-comparison"><article><h3>Currently live</h3><p><strong>{record.current_version.course.title}</strong></p><p>USD {record.current_version.course.price} · {record.current_version.course.level}</p><p>{record.current_version.sections.length} sections · {record.current_version.sections.reduce((total, section) => total + section.lessons.length, 0)} lessons · {(record.current_version.optional_content?.quizzes || []).length} quizzes</p></article><article><h3>Proposed</h3><p><strong>{course.title}</strong></p><p>USD {course.price} · {course.level}</p><p>{snapshot.sections.length} sections · {snapshot.sections.reduce((total, section) => total + section.lessons.length, 0)} lessons · {(optional.quizzes || []).length} quizzes</p></article></div></section>}

    <section className="review-panel"><h2>Course details</h2><dl><div><dt>Category</dt><dd>{snapshot.category?.name || "—"}</dd></div><div><dt>Level</dt><dd>{course.level}</dd></div><div><dt>One-time price</dt><dd>USD {course.price}</dd></div><div><dt>Snapshot fingerprint</dt><dd>{submission.snapshot_hash}</dd></div></dl><h3>Description</h3><p>{course.description}</p>{course.thumbnail && <img className="review-thumbnail" src={course.thumbnail.startsWith("http") ? course.thumbnail : `/storage/${course.thumbnail}`} alt="Course thumbnail" />}</section>

    <section className="review-panel"><h2>Curriculum</h2>{snapshot.sections.map((section) => <article className="review-section" key={section.id}><h3>{section.title}</h3>{section.lessons.map((lesson) => <div className="review-lesson" key={lesson.id}><strong>{lesson.title}</strong><small>{lesson.type}{lesson.duration ? ` · ${lesson.duration} min` : ""}</small>{lesson.type === "video" && lesson.video_url && <YouTubePreview url={lesson.video_url} />} {lesson.type === "reading" && <p>{lesson.content}</p>}</div>)}</article>)}</section>

    {!!optional.coding_projects?.length && <section className="review-panel"><h2>Coding projects</h2>{optional.coding_projects.map((project) => <article key={project.id}><h3>{project.title}</h3><p>{project.description}</p><p>{project.instructions}</p></article>)}</section>}

    {!!optional.quizzes?.length && <section className="review-panel"><h2>Quizzes</h2>{optional.quizzes.map((quiz) => <article className="review-section" key={quiz.id}><h3>{quiz.title} {quiz.is_ai_generated ? <small>AI assisted</small> : null}</h3><p>{quiz.questions?.length || 0} questions · {quiz.total_marks || 0} marks · {quiz.duration_minutes || "—"} minutes</p>{quiz.questions?.map((question) => <div className="review-lesson" key={question.id}><strong>{question.question_text}</strong>{question.options?.map((option) => <small key={option.id}>{option.is_correct ? "✓ " : ""}{option.option_text}</small>)}{question.explanation && <p>{question.explanation}</p>}</div>)}</article>)}</section>}

    <section className="review-panel"><h2>Resources</h2>{resources.length ? resources.map((resource) => <article className="review-resource" key={resource.id}><strong>{resource.title}</strong><p>{resource.description}</p>{resource.download_url ? <button onClick={() => downloadSubmissionResource(submission.id, resource).catch(() => setError("Could not download this private resource."))}>Download {resource.filename || "file"}</button> : resource.url && <a href={resource.url} target="_blank" rel="noreferrer">Open resource ↗</a>}</article>) : <p>No resources are attached to this course.</p>}</section>

    {submission.status === "pending" && <section className="review-panel"><h2>Review decision</h2><div className="review-actions"><button disabled={busy} onClick={() => decide("approve")}>{busy ? "Saving…" : "Approve and publish"}</button></div><label>Rejection reason<textarea value={reason} onChange={(event) => setReason(event.target.value)} minLength={5} maxLength={2000} rows={4} /></label><button className="review-reject" disabled={busy || reason.trim().length < 5} onClick={() => decide("reject")}>Reject submission</button></section>}
  </section>;
}

function YouTubePreview({ url }) {
  let videoId = "";
  try {
    const parsed = new URL(url);
    if (["youtube.com", "www.youtube.com", "m.youtube.com"].includes(parsed.hostname)) videoId = parsed.searchParams.get("v") || parsed.pathname.split("/").filter(Boolean).at(-1) || "";
    if (["youtu.be", "www.youtu.be"].includes(parsed.hostname)) videoId = parsed.pathname.slice(1);
  } catch { /* Invalid snapshots are shown as links below. */ }
  if (!/^[A-Za-z0-9_-]{11}$/.test(videoId)) return <a href={url} target="_blank" rel="noreferrer">Open video ↗</a>;
  return <iframe className="review-video" src={`https://www.youtube-nocookie.com/embed/${videoId}`} title="Submitted YouTube lesson" allow="encrypted-media; picture-in-picture" allowFullScreen />;
}
