import { useEffect, useRef, useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import { ArrowRight, Clock3, LockKeyhole, RefreshCw, Sparkles } from "lucide-react";
import { attemptsPath, catalogPath, quizError, startAttempt, useStudentQuiz } from "./useStudentQuiz";
import "../../style/studentAIQuiz.css";

function dateLabel(value) {
  return new Date(value).toLocaleString(undefined, { dateStyle: "medium", timeStyle: "short" });
}

function lockMessage(quiz, now) {
  switch (quiz.locked_reason) {
    case "final_locked": return "Pass three different quizzes to unlock this exam.";
    case "attempt_limit": return "All attempts used.";
    case "missing_blueprint": return "Waiting for the instructor to prepare this quiz.";
    case "outside_availability":
      if (quiz.available_from && Date.parse(quiz.available_from) > now) return "Opens " + dateLabel(quiz.available_from);
      return quiz.available_until ? "Closed " + dateLabel(quiz.available_until) : "Outside the availability window.";
    default: return quiz.locked_reason ? "Currently unavailable." : null;
  }
}

function QuizEntry({ quiz, courseId, source, now, refresh }) {
  const dialog = useRef(null);
  const request = useRef(null);
  const [starting, setStarting] = useState(false);
  const [error, setError] = useState("");
  const navigate = useNavigate();
  const locked = lockMessage(quiz, now);
  const attempts = attemptsPath(courseId, quiz.id);
  const remaining = quiz.max_attempts - quiz.attempts_used;

  useEffect(() => () => request.current?.abort(), []);

  async function start() {
    if (request.current || locked || quiz.active_attempt_id) return;
    const controller = new AbortController();
    request.current = controller;
    setStarting(true);
    try {
      const attempt = await startAttempt(courseId, quiz.id, controller.signal);
      if (!controller.signal.aborted) navigate(attempts + "/" + attempt.id);
    } catch (err) {
      if (!controller.signal.aborted) {
        dialog.current.close();
        setError(quizError(err));
        setStarting(false);
        request.current = null;
      }
    }
  }

  return <li className="sq-entry">
    <div>
      <small>{source}</small>
      <h3 dir="auto">{quiz.title}</h3>
      <div className="sq-meta">
        <span>{quiz.questions_count} {quiz.questions_count === 1 ? "question" : "questions"}</span>
        <span><Clock3 size={14} aria-hidden="true" />{quiz.duration_minutes} min</span>
        <span>{quiz.attempts_used} of {quiz.max_attempts} attempts used</span>
      </div>
      {locked && <p className="sq-lock"><LockKeyhole size={15} aria-hidden="true" />{locked}</p>}
      {quiz.results?.length > 0 && <div className="sq-history">
        {quiz.results.map(result => <Link key={result.id} to={attempts + "/" + result.id}>
          Attempt {result.attempt_number} result <ArrowRight size={14} aria-hidden="true" />
        </Link>)}
      </div>}
      {!locked && quiz.available_until && <small>Closes {dateLabel(quiz.available_until)}</small>}
    </div>
    {!locked && !error && (quiz.active_attempt_id
      ? <Link className="btn btn-teal btn-sm" to={attempts + "/" + quiz.active_attempt_id}>Resume <ArrowRight size={16} aria-hidden="true" /></Link>
      : <button className="btn btn-teal btn-sm" onClick={() => dialog.current.showModal()}>Start quiz</button>)}
    {error && <div className="sq-error" role="alert">{error} <button onClick={refresh}>Check attempts</button></div>}
    <dialog ref={dialog} className="sq-dialog" aria-labelledby={"start-" + quiz.id}
      aria-describedby={"rules-" + quiz.id} onCancel={e => { if (starting) e.preventDefault(); }}>
      <h2 id={"start-" + quiz.id}>Start “{quiz.title}”?</h2>
      <div className="sq-meta">
        <span>{quiz.difficulty}</span><span>{quiz.total_marks} marks</span><span>{quiz.pass_score}% to pass</span>
      </div>
      <div id={"rules-" + quiz.id}>
        <p>You have {remaining} {remaining === 1 ? "attempt" : "attempts"} left. The {quiz.duration_minutes}-minute timer starts when your questions are ready and keeps running if you leave.</p>
        {quiz.available_until && <p>The quiz closes on {dateLabel(quiz.available_until)}, even if you have time left.</p>}
        <p className="sq-warning">Starting uses one attempt. Answers save automatically. When time runs out, only saved answers count.</p>
      </div>
      <div className="sq-actions">
        <button className="btn btn-outline" disabled={starting} onClick={() => dialog.current.close()}>Cancel</button>
        <button className="btn btn-teal" disabled={starting} onClick={start}>{starting ? "Starting…" : "Start attempt"}</button>
      </div>
    </dialog>
  </li>;
}

export default function PersonalizedQuizzes({ course }) {
  const { data, error, retry, receivedAt } = useStudentQuiz(catalogPath(course.id));
  if (data?.quizzes.length === 0) return null;

  const names = new Map([["course:" + course.id, "Final exam"]]);
  for (const section of course.sections) {
    names.set("section:" + section.id, section.title);
    if (section.original_section_id) names.set("section:" + section.original_section_id, section.title);
    for (const lesson of section.lessons) {
      names.set("lesson:" + lesson.id, lesson.title);
      if (lesson.original_lesson_id) names.set("lesson:" + lesson.original_lesson_id, lesson.title);
    }
  }

  return <section className="learning-card sq-catalog" id="personalized-quizzes" aria-labelledby="sq-heading">
    <div className="sq-heading">
      <h2 id="sq-heading"><Sparkles size={21} aria-hidden="true" /> Personalized quizzes</h2>
      <button className="sq-refresh" onClick={retry} aria-label="Refresh personalized quizzes" disabled={!data && !error}>
        <RefreshCw size={17} aria-hidden="true" />
      </button>
    </div>
    {error && <div className="sq-error" role="alert">{error} <button onClick={retry}>Try again</button></div>}
    {!data && !error && <p role="status">Checking availability…</p>}
    {data && <ul>{data.quizzes.map(quiz => <QuizEntry key={quiz.id} quiz={quiz} courseId={course.id}
      source={names.get(quiz.quizzable_type + ":" + quiz.quizzable_id)} now={receivedAt} refresh={retry} />)}</ul>}
  </section>;
}
