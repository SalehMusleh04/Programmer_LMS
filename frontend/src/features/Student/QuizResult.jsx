import { Link } from "react-router-dom";
import { CircleCheck, Clock3, RefreshCw } from "lucide-react";
import { questionTypes } from "../quizTypes";
import { useStudentQuiz } from "./useStudentQuiz";

function pendingMessage(data, checking) {
  if (data.status === "pending_review") return "Your instructor will review your submission before releasing the result.";
  if (data.status === "completed") return "Grading is complete. Your score will appear when results are released.";
  if (data.delayed) return "Grading is delayed. Your submission is saved. Contact your instructor if the delay continues.";
  return checking ? "Your answers are being graded. This page will update automatically."
    : "Your submission is saved. Check again later from the course page.";
}

export default function QuizResult({ path, coursePath, number, expired }) {
  const { data, error, retry, checking } = useStudentQuiz(path + "/result");
  if (!data) return error
    ? <div className="sq-error" role="alert">{error} <button onClick={retry}>Check result</button></div>
    : <p role="status">Checking result…</p>;

  if (!data.published_at) return <section className="learning-card sq-message">
    <Clock3 size={32} aria-hidden="true" />
    <h2>{expired ? "Time’s up" : "Attempt " + number + " submitted"}</h2>
    {expired && <p>Only answers saved before the deadline count.</p>}
    <p role="status">{pendingMessage(data, checking)}</p>
    <div className="sq-result-links">
      <Link className="btn btn-teal" to={coursePath}>View course</Link>
      {!checking && <button className="btn btn-outline" onClick={retry}>
        <RefreshCw size={16} aria-hidden="true" /> Check result
      </button>}
    </div>
  </section>;

  return <section className="learning-card sq-results">
    <div className="sq-heading">
      <div>
        <h2>Attempt {number} result</h2>
        <div className="sq-meta">Submitted {new Date(data.submitted_at).toLocaleString()}</div>
      </div>
      <Link className="btn btn-outline" to={coursePath}>View course</Link>
    </div>
    <div className="sq-score" role="status" data-pass={data.passed}>
      <strong>{data.score}%</strong>
      <div>
        <b>{data.passed && <CircleCheck size={18} aria-hidden="true" />}{data.passed ? "Passed" : "Did not pass"}</b>
        {Number(data.earned_marks)} of {data.total_marks} marks · {data.pass_score}% to pass
      </div>
    </div>
    <h3>Marks by question</h3>
    <ol>
      {data.questions.map(q => {
        const earned = Number(q.earned_marks);
        return <li key={q.id}>
          <span>{q.order}. {questionTypes[q.type]}</span>
          <small>{earned === Number(q.marks) ? "Full credit" : earned > 0 ? "Partial credit" : "No credit"}</small>
          <strong>{earned} / {Number(q.marks)}</strong>
        </li>;
      })}
    </ol>
  </section>;
}
