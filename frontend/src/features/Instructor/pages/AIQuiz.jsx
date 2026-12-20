import { useEffect, useRef, useState } from "react";
import { Link, Navigate, Route, Routes, useLocation, useNavigate, useParams, useSearchParams } from "react-router-dom";
import { deleteQuiz, getCourses, getQuiz, listQuizzes, publishQuiz } from "../api/quizzesApi";
import { errorMessage, useAIQuiz } from "../hooks/useAIQuiz";
import { canonicalCourseIdForQuiz, questionTypes, quizPath } from "../quizConfig";
import Icon from "../components/InstructorIcon";
import { EmptyQuizArt, LoadState, QuizBack, QuizStatus, SectionTitle, Summary } from "../components/QuizUI";
import QuizForm from "../components/QuizForm";
import QuizBlueprint from "../components/QuizBlueprint";
import QuizGrading from "../components/QuizGrading";
import QuizReview from "./QuizReview";
import ManualQuizzes from "./ManualQuizzes";
import "../styles/aiQuiz.css";

function loadCourses(_, signal) {
  return getCourses(signal);
}

function loadPage(query, signal) {
  return listQuizzes(new URLSearchParams(query), signal);
}

function QuizLibrary({ courses }) {
  const [params, setParams] = useSearchParams();
  const { state } = useLocation();
  const request = useAIQuiz(loadPage, params.toString());
  const page = request.data;
  const filtered = params.has("course_id") || params.has("is_published");

  function select(key, value) {
    const next = new URLSearchParams(params);
    if (key !== "page") next.delete("page");
    if (value === "") next.delete(key);
    else next.set(key, value);
    setParams(next);
  }

  const create = <div className="q-actions">
    <Link className="q-btn" to={quizPath + "/manual"}>Manual quizzes</Link>
    <Link className="q-btn primary" to={quizPath + "/new"}><Icon name="plus" />Create AI quiz</Link>
  </div>;
  return <>
    <div className="q-heading">
      <div>
        <h1>AI Quizzes</h1>
        <p>Manage personalized assessments for your courses.</p>
      </div>
      {page && (page.total > 0 || filtered) && create}
      {page && page.total === 0 && !filtered && <Link className="q-btn" to={quizPath + "/manual"}>Manual quizzes</Link>}
    </div>
    {state?.deleted && <p role="status" className="q-notice">Quiz deleted.</p>}
    <section className="q-panel q-library" aria-label="Quiz library">
      <div className="q-toolbar">
        <div className="q-tabs" role="group" aria-label="Publication status">
          {[["", "All quizzes"], ["1", "Published"], ["0", "Drafts"]].map(([value, label]) =>
            <button key={label} type="button" aria-pressed={(params.get("is_published") ?? "") === value}
              onClick={() => select("is_published", value)}>{label}</button>)}
        </div>
        <label className="q-filter">
          <Icon name="book" size={17} />
          <select aria-label="Filter by course" value={params.get("course_id") ?? ""}
            disabled={!courses.data} onChange={e => select("course_id", e.target.value)}>
            <option value="">All courses</option>
            {courses.data?.map(c => <option key={c.id} value={c.id}>{c.title}</option>)}
          </select>
        </label>
      </div>
      {courses.error && <LoadState request={courses} />}
      <LoadState request={request} />
      {page && !page.data.length && <div className="q-empty">
        <EmptyQuizArt />
        <h2>{filtered || params.has("page") ? "No matching quizzes" : "Create your first quiz"}</h2>
        <p>{filtered || params.has("page")
          ? "Change the course or publication filter to see more quizzes."
          : "Choose a course, section or lesson, then set the question mix and grading rules."}</p>
        {filtered || params.has("page") ? <button className="q-btn" onClick={() => setParams({})}>Show all quizzes</button> : create}
      </div>}
      {!!page?.data.length && <>
        <div className="q-list-header" aria-hidden="true">
          <span>Quiz &amp; source</span><span>Questions</span><span>Duration</span><span>Attempts</span><span>Status</span><span />
        </div>
        <ul className="q-list">
          {page.data.map(quiz => {
            const path = quizPath + "/" + quiz.id;
            return <li key={quiz.id}>
              <div className="q-title-cell">
                <Link to={path}>{quiz.title}</Link>
                <small>{quiz.quizzable_type} · {quiz.quizzable.title} · ID {quiz.quizzable_id}</small>
              </div>
              <span>{quiz.questions_count}<span className="q-mobile"> questions</span></span>
              <span>{quiz.duration_minutes} min</span>
              <span>{quiz.attempts_count}<span className="q-mobile"> attempts</span></span>
              <QuizStatus published={quiz.is_published} />
              <div className="q-actions">
                <Link to={path} className="q-btn small" aria-label={"View " + quiz.title}>View</Link>
                <Link to={path + "/edit"} className="q-btn small" aria-label={"Edit " + quiz.title}><Icon name="edit" size={16} /></Link>
              </div>
            </li>;
          })}
        </ul>
        <div className="q-page">
          <span>{page.from}–{page.to} of {page.total}</span>
          {page.last_page > 1 && <div className="q-actions">
            <button className="q-btn small" disabled={page.current_page === 1}
              onClick={() => select("page", page.current_page - 1)}>Previous</button>
            <button className="q-btn small" disabled={page.current_page >= page.last_page}
              onClick={() => select("page", page.current_page + 1)}>Next</button>
          </div>}
        </div>
      </>}
    </section>
  </>;
}

const localDate = value => new Date(value).toLocaleString(undefined, { dateStyle: "medium", timeStyle: "short" });

function QuizDetails({ initial, courses }) {
  const [quiz, setQuiz] = useState(initial);
  const { state } = useLocation();
  const [notice, setNotice] = useState(state?.notice);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  const dialog = useRef(null);
  const navigate = useNavigate();
  const config = initial.quizzable;
  const courseId = canonicalCourseIdForQuiz(initial);
  const course = courses.data?.find(c => String(c.id) === String(courseId));
  const source = [course?.title, config.section?.title, quiz.quizzable_type !== "course" ? config.title : null]
    .filter(Boolean).join(" / ") + ` · ${quiz.quizzable_type} ID ${quiz.quizzable_id}`;

  async function change(remove) {
    if (busy) return;
    setBusy(true);
    setError("");
    setNotice("");
    try {
      if (remove) {
        await deleteQuiz(quiz.id);
        navigate(quizPath, { replace: true, state: { deleted: true } });
      } else {
        const next = await publishQuiz(quiz.id, false);
        setQuiz(next);
        setNotice("Quiz moved to drafts. Students can no longer start new attempts.");
      }
    } catch (err) {
      setError(errorMessage(err));
    } finally {
      setBusy(false);
      if (remove) dialog.current?.close();
    }
  }

  return <>
    <QuizBack />
    <div className="q-heading">
      <div><QuizStatus published={quiz.is_published} /><h1>{quiz.title}</h1><p>{source}</p></div>
      <div className="q-actions">
        <Link className="q-btn" to={quizPath + "/" + quiz.id + "/edit"}><Icon name="edit" />Edit quiz</Link>
        {quiz.is_published && <button className="q-btn" disabled={busy} onClick={() => change(false)}>
          Unpublish
        </button>}
      </div>
    </div>
    {notice && <p className="q-notice" role="status">{notice}</p>}
    {error && <p className="q-alert" role="alert">{error}</p>}
    <QuizGrading quizId={quiz.id} />
    {course?.status === "published"
      ? <p className="q-help">This quiz is attached to the active student version (target ID {quiz.quizzable_id}). Students enrolled in older course versions keep their existing version and will not receive this new quiz.</p>
      : <p className="q-help">This quiz will become available after the course is published and students enroll in this version.</p>}
    <QuizBlueprint quiz={quiz} courseId={courseId} publishing={busy}
      onPublish={async () => {
        if (busy) return;
        setBusy(true);
        setError("");
        try {
          const next = await publishQuiz(quiz.id, true, true);
          setQuiz(next);
          setNotice("Quiz published successfully! Your students can now access it.");
        } catch (err) {
          setError(errorMessage(err));
        } finally {
          setBusy(false);
        }
      }} />
    <div className="q-columns">
      <section className="q-panel q-pad">
        <SectionTitle icon="list">Question mix</SectionTitle>
        <Summary rows={Object.entries(quiz.question_types ?? {}).map(([key, count]) => [questionTypes[key], count])} />
        <div className="q-total">Total questions <strong>{quiz.questions_count}</strong></div>
        <SectionTitle icon="calendar">Availability</SectionTitle>
        <Summary rows={[
          ["Opens", quiz.available_from ? localDate(quiz.available_from) : "On publication"],
          ["Closes", quiz.available_until ? localDate(quiz.available_until) : "No end date"],
          ["Student attempts", quiz.attempts_count],
        ]} />
      </section>
      <section className="q-panel q-pad">
        <SectionTitle icon="sliders">Quiz settings</SectionTitle>
        <Summary rows={[
          ["Content source", quiz.quizzable_type], ["Difficulty", quiz.difficulty],
          ["Language", quiz.programming_language || "Not specified"], ["Duration", quiz.duration_minutes + " min"],
          ["Total marks", quiz.total_marks], ["Passing score", quiz.pass_score + "%"],
          ["Max attempts", quiz.max_attempts], ["Result release", quiz.requires_review ? "After review" : "Automatic"],
        ]} />
        {quiz.attempts_count > 0 ? <p className="q-help">Quizzes with attempts can be unpublished but cannot be deleted.</p> :
          <button className="q-btn danger" disabled={busy} onClick={() => dialog.current.showModal()}>
            <Icon name="trash" />Delete quiz
          </button>}
      </section>
    </div>
    <dialog ref={dialog} className="q-dialog" role="alertdialog" aria-labelledby="delete-title" aria-describedby="delete-description"
      onCancel={e => { if (busy) e.preventDefault(); }}>
      <h2 id="delete-title">Delete quiz?</h2>
      <p id="delete-description">“{quiz.title}” will be permanently deleted. This cannot be undone.</p>
      <div className="q-actions">
        <button className="q-btn" disabled={busy} onClick={() => dialog.current.close()}>Cancel</button>
        <button className="q-btn danger" disabled={busy} onClick={() => change(true)}>Delete permanently</button>
      </div>
    </dialog>
  </>;
}

function QuizRoute({ courses, edit }) {
  const { quizId } = useParams();
  const request = useAIQuiz(getQuiz, /^\d+$/.test(quizId) ? quizId : null);
  if (!/^\d+$/.test(quizId)) return <Navigate replace to={quizPath} />;
  if (!request.data) return <><QuizBack /><LoadState request={request} /></>;
  return edit ? <QuizForm key={quizId} quiz={request.data} courses={courses} />
    : <QuizDetails key={quizId} initial={request.data} courses={courses} />;
}

export default function AIQuiz() {
  const courses = useAIQuiz(loadCourses);
  const { pathname } = useLocation();
  useEffect(() => { window.scrollTo(0, 0); }, [pathname]);
  return <main className="quiz-workspace">
    <Routes>
      <Route index element={<QuizLibrary courses={courses} />} />
      <Route path="manual/*" element={<ManualQuizzes />} />
      <Route path="new" element={<QuizForm courses={courses} />} />
      <Route path=":quizId" element={<QuizRoute key="details" courses={courses} />} />
      <Route path=":quizId/edit" element={<QuizRoute key="edit" courses={courses} edit />} />
      <Route path=":quizId/attempts/:attemptId/review" element={<QuizReview />} />
      <Route path="*" element={<Navigate replace to={quizPath} />} />
    </Routes>
  </main>;
}
