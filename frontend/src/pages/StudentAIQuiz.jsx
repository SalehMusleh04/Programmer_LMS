import { useEffect, useState } from "react";
import { Link, Navigate, useParams, useSearchParams } from "react-router-dom";
import { ArrowLeft, ChevronLeft, ChevronRight, Clock3, Code2, Sparkles } from "lucide-react";
import { attemptsPath, useStudentQuiz } from "../features/Student/useStudentQuiz";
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

function AttemptMessage({ status, reason, coursePath }) {
  const preparing = status === "generating";
  const failed = status === "failed";
  const expired = status === "expired";
  return <section className="learning-card sq-message" role={failed ? "alert" : "status"}>
    {preparing && <Sparkles size={32} aria-hidden="true" />}
    <h2>{preparing ? "Preparing your questions" : failed ? "Couldn’t prepare the quiz"
      : expired ? "Time’s up" : "This attempt has ended"}</h2>
    {preparing && <p>Your timer starts when all questions are ready. This page will update automatically.</p>}
    {failed && <p>{failures[reason] ?? "Please try again later."} This didn’t count as an attempt.</p>}
    {expired && <p>The time for this attempt has ended. Check your course for remaining attempts.</p>}
    {!preparing && <Link className="btn btn-teal" to={coursePath}>View course</Link>}
  </section>;
}

function Question({ item, language }) {
  const blocks = item.type === "arrange_blocks";
  const options = item.type === "true_false" ? ["True", "False"] : item.options;
  return <article className="learning-card sq-question">
    <div className="sq-heading">
      <span className="sq-kind">{questionTypes[item.type]}</span>
      <strong>{Number(item.marks)} {Number(item.marks) === 1 ? "mark" : "marks"}</strong>
    </div>
    <h2 dir="auto">{item.question_text}</h2>
    {item.starter_code && <div className="sq-code">
      <div><Code2 size={17} aria-hidden="true" />{language || "Code"}</div>
      <pre tabIndex={0} aria-label="Question code" dir="ltr"><code>{item.starter_code}</code></pre>
    </div>}
    {options?.length > 0 && <ol className="sq-options" aria-label={blocks ? "Code blocks" : "Options"}>
      {options.map((option, i) => <li key={i}>
        <span>{String.fromCharCode(65 + i)}</span>
        {blocks ? <pre dir="ltr" tabIndex={0}><code>{option}</code></pre> : <span dir="auto">{option}</span>}
      </li>)}
    </ol>}
  </article>;
}

function formatTime(seconds) {
  const parts = [Math.floor(seconds / 60) % 60, seconds % 60];
  if (seconds >= 3600) parts.unshift(Math.floor(seconds / 3600));
  return parts.map(n => String(n).padStart(2, "0")).join(":");
}

function Viewer({ attempt, receivedAt, coursePath }) {
  const [params, setParams] = useSearchParams();
  const { questions, quiz } = attempt;
  const selected = Number(params.get("question"));
  const index = Number.isInteger(selected) && selected > 0 && selected <= questions.length ? selected - 1 : 0;
  // Anchor to the server clock so a wrong time zone or clock won't reset the attempt.
  const duration = Date.parse(attempt.expires_at) - Date.parse(attempt.server_time);
  const [seconds, setSeconds] = useState(() => Math.ceil(duration / 1000));
  useEffect(() => {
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
  }, [duration, receivedAt]);

  if (!(seconds > 0)) return <AttemptMessage status="expired" coursePath={coursePath} />;

  function select(next) {
    setParams({ question: String(next + 1) }, { replace: true });
    window.scrollTo(0, 0);
  }

  return <>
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
        <p className="sq-warning">View only. Answering and submission are unavailable.</p>
        <div aria-live="polite" className="sq-position">Question {index + 1} of {questions.length}</div>
        <Question key={questions[index].id} item={questions[index]} language={quiz.programming_language} />
        <div className="sq-actions">
          <button className="btn btn-outline" disabled={!index} onClick={() => select(index - 1)}>
            <ChevronLeft size={16} aria-hidden="true" />Previous
          </button>
          {index + 1 < questions.length
            ? <button className="btn btn-teal" onClick={() => select(index + 1)}>Next<ChevronRight size={16} aria-hidden="true" /></button>
            : <Link className="btn btn-teal" to={coursePath}>View course</Link>}
        </div>
      </div>
      <nav className="learning-card sq-jump" aria-label="Questions">
        <h2>Questions</h2>
        <div>{questions.map((question, i) =>
          <button key={question.id} aria-current={index === i ? "step" : undefined}
            aria-label={"Question " + question.order + ", " + questionTypes[question.type]}
            onClick={() => select(i)}>{question.order}</button>)}</div>
        <p>You can resume from the course page. The timer keeps running.</p>
      </nav>
    </div>
  </>;
}

function Attempt({ path, coursePath }) {
  const { data, error, receivedAt, retry } = useStudentQuiz(path);
  useEffect(() => { window.scrollTo(0, 0); }, []);
  return <div className="sq-view">
    <Link className="sq-back" to={coursePath}><ArrowLeft size={16} aria-hidden="true" />Back to course</Link>
    {error && <div role="alert" className="sq-error">{error} <button onClick={retry}>Check attempt</button></div>}
    {!data && !error && <div className="learning-card sq-loading" role="status" aria-label="Loading attempt">
      <span /><span /><span />
    </div>}
    {data && <>
      <h1 dir="auto">{data.quiz.title}</h1>
      {data.status === "in_progress"
        ? <Viewer attempt={data} receivedAt={receivedAt} coursePath={coursePath} />
        : <AttemptMessage status={data.status} reason={data.reason} coursePath={coursePath} />}
    </>}
  </div>;
}

export default function StudentAIQuiz() {
  const { courseId, quizId, attemptId } = useParams();
  if (![courseId, quizId, attemptId].every(id => /^[1-9]\d*$/.test(id))) return <Navigate replace to="/my-courses" />;
  const path = attemptsPath(courseId, quizId) + "/" + attemptId;
  return <Attempt key={path} path={path} coursePath={"/courses/" + courseId + "/learn"} />;
}
