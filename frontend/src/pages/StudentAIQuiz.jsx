import { useEffect, useRef, useState } from "react";
import { Link, Navigate, useNavigate, useParams, useSearchParams } from "react-router-dom";
import { ArrowLeft, Check, ChevronLeft, ChevronRight, Clock3, Code2, Sparkles } from "lucide-react";
import { attemptsPath, quizError, startAttempt, useStudentQuiz } from "../features/Student/useStudentQuiz";
import QuizInput from "../features/Student/QuizInput";
import QuizResult from "../features/Student/QuizResult";
import useQuizAnswers, { answerValue, isProgram } from "../features/Student/useQuizAnswers";
import { questionTypes } from "../features/quizTypes";
import "../style/learning.css";
import "../style/studentAIQuiz.css";

const failures = {
  quota_reached: "The generation limit has been reached. Please try again later.",
  generation_timeout: "Preparation timed out. Please try again later.",
  quiz_changed: "The quiz changed during preparation. Check the course for updates.",
  invalid_questions: "The questions didn’t pass validation. You can start again from the course.",
  provider_rejected: "The quiz service rejected the request. Please contact your instructor before trying again.",
  provider_unavailable: "Question generation is temporarily unavailable. Try again later.",
};

function AttemptMessage({ status, reason, coursePath, path, number, onRetry, retrying, retryError }) {
  if (["submitted", "expired", "grading", "pending_review", "completed"].includes(status)) {
    return <QuizResult path={path} coursePath={coursePath} number={number} expired={status === "expired"} />;
  }
  const preparing = status === "generating";
  const failed = status === "failed";
  return <section className="learning-card sq-message" role={failed ? "alert" : "status"}>
    {preparing && <Sparkles size={32} aria-hidden="true" />}
    <h2>{preparing ? "Preparing your questions" : failed ? "Couldn’t prepare the quiz"
      : "This attempt has ended"}</h2>
    {preparing && <p>Your timer starts when all questions are ready. This page will update automatically.</p>}
    {failed && <p>{failures[reason] ?? "Please try again later."} This didn’t count as an attempt.</p>}
    {failed && onRetry && <div className="sq-actions">
      <button className="btn btn-teal" disabled={retrying} onClick={onRetry}>
        {retrying ? "Retrying…" : "Retry preparation"}
      </button>
      <Link className="btn btn-outline" to={coursePath}>View course</Link>
    </div>}
    {retryError && <p className="sq-error" role="alert">{retryError}</p>}
    {!preparing && !failed && <Link className="btn btn-teal" to={coursePath}>View course</Link>}
  </section>;
}

function Question({ item, language, value, onChange }) {
  return <article className="learning-card sq-question">
    <div className="sq-heading">
      <span className="sq-kind">{questionTypes[item.type]}</span>
      <strong>{Number(item.marks)} {Number(item.marks) === 1 ? "mark" : "marks"}</strong>
    </div>
    <h2 dir="auto">{item.question_text}</h2>
    {item.starter_code && !isProgram(item.type) && <div className="sq-code">
      <div><Code2 size={17} aria-hidden="true" />{language || "Code"}</div>
      <pre tabIndex={0} aria-label="Question code" dir="ltr"><code>{item.starter_code}</code></pre>
    </div>}
    <QuizInput item={item} value={value} language={language} onChange={onChange} />
    {value != null && <button className="sq-clear" onClick={() => onChange(null)}>
      {isProgram(item.type) ? "Clear answer and restore starter code" : "Clear answer"}
    </button>}
  </article>;
}

function formatTime(seconds) {
  const parts = [Math.floor(seconds / 60) % 60, seconds % 60];
  if (seconds >= 3600) parts.unshift(Math.floor(seconds / 3600));
  return parts.map(n => String(n).padStart(2, "0")).join(":");
}

function Viewer({ attempt, receivedAt, coursePath, path, refresh }) {
  const dialog = useRef(null);
  const heading = useRef(null);
  const [params, setParams] = useSearchParams();
  const { questions, quiz } = attempt;
  const selected = Number(params.get("question"));
  const index = Number.isInteger(selected) && selected > 0 && selected <= questions.length ? selected - 1 : 0;
  // Anchor to the server clock so a wrong time zone or clock won't reset the attempt.
  const duration = Date.parse(attempt.expires_at) - Date.parse(attempt.server_time);
  const { drafts, change, saving, saved, submitting, closed, error, submitError, conflict, flush } =
    useQuizAnswers(path, questions, receivedAt + duration);
  const [seconds, setSeconds] = useState(() => Math.ceil(duration / 1000));
  useEffect(() => {
    if (closed) return;
    function tick() {
      const left = Math.ceil((duration - (Date.now() - receivedAt)) / 1000);
      setSeconds(left);
      if (left <= 0) {
        clearInterval(timer);
        document.removeEventListener("visibilitychange", tick);
      }
    }
    const timer = setInterval(tick, 1000);
    document.addEventListener("visibilitychange", tick);
    return () => {
      clearInterval(timer);
      document.removeEventListener("visibilitychange", tick);
    };
  }, [duration, receivedAt, closed]);

  useEffect(() => {
    if (seconds <= 0 && !closed && !submitting) refresh();
  }, [seconds, closed, submitting, refresh]);

  if (closed) return <>
    <QuizHeading title={quiz.title} coursePath={coursePath} />
    <AttemptMessage status={closed} coursePath={coursePath} path={path} number={attempt.attempt_number} />
  </>;
  if (seconds <= 0) return <p role="status">Checking submission…</p>;

  const current = questions[index];
  const answered = q => answerValue(drafts[q.id]) != null;
  const remaining = questions.filter(q => !answered(q));
  const completed = questions.length - remaining.length;
  const review = () => dialog.current.showModal();

  async function submit() {
    if (!await flush(true)) {
      dialog.current?.close();
      heading.current?.focus();
    }
  }

  function select(next) {
    dialog.current.close();
    flush();
    heading.current.focus();
    setParams({ question: String(next + 1) }, { replace: true });
    window.scrollTo(0, 0);
  }

  return <>
    <QuizHeading title={quiz.title} coursePath={coursePath} onLeave={event => {
      if ((saving || error) && !window.confirm("Some changes may not be saved. Leave this attempt?")) event.preventDefault();
    }} />
    <div className="sq-heading sq-attempt-info">
      <div className="sq-meta">
        <span>Attempt {attempt.attempt_number}</span>
        <span>{quiz.total_marks} marks</span>
        <span>{quiz.pass_score}% to pass</span>
      </div>
      <div className="sq-time" role="timer" data-low={seconds <= 60}>
        <Clock3 size={18} aria-hidden="true" />{formatTime(seconds)} left
      </div>
    </div>
    <div className="learning-layout sq-layout">
      <div>
        <div className="sq-heading sq-position" ref={heading} tabIndex={-1}>
          <span aria-live="polite">Question {index + 1} of {questions.length}</span>
          <span role="status">{submitError ? "Submission unconfirmed" : error ? "Unsaved changes" : saving ? "Saving…" : saved ? "All changes saved" : "Autosave on"}</span>
        </div>
        {error && <div role="alert" className="sq-error">{error} {conflict
          ? <button onClick={() => { if (window.confirm("Discard local changes and reload saved answers?")) refresh(); }}>Reload saved answers</button>
          : submitError ? <button onClick={review}>Review &amp; retry</button>
          : <button onClick={() => flush()}>Retry save</button>}</div>}
        <Question key={current.id} item={current} language={quiz.programming_language}
          value={drafts[current.id]} onChange={value => change(current, value)} />
        <div className="sq-actions">
          <button className="btn btn-outline" disabled={!index} onClick={() => select(index - 1)}>
            <ChevronLeft size={16} aria-hidden="true" />Previous
          </button>
          {index + 1 < questions.length
            ? <button className="btn btn-teal" onClick={() => select(index + 1)}>Next<ChevronRight size={16} aria-hidden="true" /></button>
            : <button className="btn btn-teal" disabled={conflict} onClick={review}>Review answers</button>}
        </div>
      </div>
      <nav className="learning-card sq-jump" aria-label="Questions">
        <h2>{completed} of {questions.length} answered</h2>
        <progress value={completed} max={questions.length} aria-label="Questions answered" />
        <div>{questions.map((question, i) =>
          <button key={question.id} aria-current={index === i ? "step" : undefined}
            data-answered={answered(question)}
            aria-label={"Question " + question.order + ", " + questionTypes[question.type] + (answered(question) ? ", answered" : ", unanswered")}
            onClick={() => select(i)}>{question.order}{answered(question) && <Check size={12} aria-hidden="true" />}</button>)}</div>
        <button className="btn btn-teal" disabled={conflict} onClick={review}>Review &amp; submit</button>
        <p>Wait for changes to save before leaving. The timer keeps running.</p>
      </nav>
      <dialog className="sq-dialog" ref={dialog} aria-labelledby="sq-review" aria-describedby="sq-final"
        onCancel={e => { if (submitting) e.preventDefault(); }}>
        <h2 id="sq-review">Review answers</h2>
        <p>{completed} of {questions.length} answered · {formatTime(seconds)} left</p>
        {remaining.length > 0 && <>
          <strong>Unanswered questions</strong>
          <div className="sq-missing">
            {remaining.map(q => <button key={q.id} disabled={submitting} aria-label={"Go to question " + q.order}
              onClick={() => select(questions.indexOf(q))}>{q.order}</button>)}
          </div>
        </>}
        <p className="sq-warning" id="sq-final">You can’t change your answers after submission.</p>
        <div className="sq-actions">
          <button className="btn btn-outline" disabled={submitting} onClick={() => dialog.current.close()}>Keep working</button>
          <button className="btn btn-teal" disabled={submitting || conflict} onClick={submit}>{submitting ? "Submitting…" : "Submit quiz"}</button>
        </div>
      </dialog>
    </div>
  </>;
}

function QuizHeading({ title, coursePath, onLeave }) {
  return <>
    <Link className="sq-back" to={coursePath} onClick={onLeave}><ArrowLeft size={16} aria-hidden="true" />Back to course</Link>
    {title && <h1 dir="auto">{title}</h1>}
  </>;
}

function Attempt({ path, coursePath, courseId, quizId }) {
  const { data, error, receivedAt, retry } = useStudentQuiz(path);
  const navigate = useNavigate();
  const [retrying, setRetrying] = useState(false);
  const [retryError, setRetryError] = useState("");
  useEffect(() => { window.scrollTo(0, 0); }, []);

  async function retryPreparation() {
    if (retrying) return;
    setRetrying(true);
    setRetryError("");
    try {
      const attempt = await startAttempt(courseId, quizId);
      navigate(attemptsPath(courseId, quizId) + "/" + attempt.id, { replace: true });
    } catch (failure) {
      setRetryError(quizError(failure));
      setRetrying(false);
    }
  }

  return <div className="sq-view">
    {data?.status !== "in_progress" && <QuizHeading title={data?.quiz.title} coursePath={coursePath} />}
    {error && <div role="alert" className="sq-error">{error} <button onClick={retry}>Check attempt</button></div>}
    {!data && !error && <div className="learning-card sq-loading" role="status" aria-label="Loading attempt">
      <span /><span /><span />
    </div>}
    {data && <>
      {data.status === "in_progress"
        ? <Viewer path={path} refresh={retry} attempt={data} receivedAt={receivedAt} coursePath={coursePath} />
        : <AttemptMessage status={data.status} reason={data.reason} coursePath={coursePath} path={path}
          number={data.attempt_number} onRetry={data.status === "failed" ? retryPreparation : null}
          retrying={retrying} retryError={retryError} />}
    </>}
  </div>;
}

export default function StudentAIQuiz() {
  const { courseId, quizId, attemptId } = useParams();
  if (![courseId, quizId, attemptId].every(id => /^[1-9]\d*$/.test(id))) return <Navigate replace to="/my-courses" />;
  const path = attemptsPath(courseId, quizId) + "/" + attemptId;
  return <Attempt key={path} path={path} courseId={courseId} quizId={quizId}
    coursePath={"/courses/" + courseId + "/learn"} />;
}
