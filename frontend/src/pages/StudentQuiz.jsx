import { useEffect, useState } from "react";
import { useDispatch, useSelector } from "react-redux";
import { Link, useParams } from "react-router-dom";
import { fetchQuiz, submitQuiz } from "../store/quizSlice";
import "../style/learning.css";

export default function StudentQuiz() {
  const { courseId, quizId } = useParams();
  const dispatch = useDispatch();
  const { data, result, loading, error } = useSelector((state) => state.quiz);
  const [answers, setAnswers] = useState({});
  const [secondsLeft, setSecondsLeft] = useState(null);

  useEffect(() => {
    setAnswers({});
    setSecondsLeft(null);
    dispatch(fetchQuiz({ courseId, quizId }));
  }, [courseId, quizId, dispatch]);

  useEffect(() => {
    if (!data?.expires_at) return undefined;
    const update = () => setSecondsLeft(Math.max(0, Math.ceil((new Date(data.expires_at).getTime() - Date.now()) / 1000)));
    update();
    const timer = window.setInterval(update, 1000);
    return () => window.clearInterval(timer);
  }, [data?.expires_at]);

  if (!data) {
    return (
      <p className={`state-msg ${error ? "error" : ""}`}>
        {error || "Loading quiz..."}
      </p>
    );
  }

  return (
    <>
      <div className="learning-hero">
        <Link to={`/courses/${courseId}/learn`}>
          ← Back to course
        </Link>
        <h1>{data.title}</h1>
        <p>Passing score: {data.pass_score}%</p>
      </div>

      <div className="learning-card quiz-card">
        {result ? (
          <div className="learning-empty">
            <h2>{result.passed ? "Well done!" : "Keep practicing"}</h2>
            <p>
              Your score:
              <strong> {result.score}%</strong>
               · {result.passed ? "Passed" : "Not passed"}
            </p>
            <Link
              className="btn btn-teal"
              to={`/courses/${courseId}/learn`}
            >
              Back to course
            </Link>
            {(
              <button
                className="btn btn-outline"
                onClick={() => {
                  setAnswers({});
                  dispatch(fetchQuiz({ courseId, quizId }));
                }}
              >
                Try again
              </button>
            )}
          </div>
        ) : (
          <form
            onSubmit={(event) => {
              event.preventDefault();
                dispatch(submitQuiz({ courseId, quizId, attemptId: data.attempt_id, answers }));
            }}
          >
            {data.questions.map((question, index) => (
              <fieldset className="quiz-question" key={question.id}>
                <legend>
                  {index + 1}. {question.question_text}
                </legend>
                {question.options.map((option) => (
                  <label key={option.id}>
                    <input
                      required
                      type="radio"
                      name={`question-${question.id}`}
                      value={option.id}
                      checked={answers[question.id] === option.id}
                      onChange={() =>
                        setAnswers({
                          ...answers,
                          [question.id]: option.id,
                        })
                      }
                    />
                    {option.option_text}
                  </label>
                ))}
              </fieldset>
            ))}

            {secondsLeft !== null && <p role="timer" aria-live="polite">
              Time remaining: {Math.floor(secondsLeft / 60)}:{String(secondsLeft % 60).padStart(2, "0")}
            </p>}

            {error && (
              <p className="state-msg error">
                {error}
              </p>
            )}

            <button
              className="btn btn-teal"
              disabled={loading || !data.questions.length}
            >
              {loading ? "Submitting..." : "Submit answers"}
            </button>
          </form>
        )}
      </div>
      {data.attempts?.length > 0 && (
        <section className="learning-card quiz-card">
          <h2>Previous attempts</h2>
          {data.attempts.map((attempt, index) => (
            <div className="learning-row" key={attempt.id}>
              <span>Attempt {data.attempts.length - index} · {attempt.score}%</span>
              <small>{attempt.passed ? "Passed" : "Not passed"}</small>
            </div>
          ))}
        </section>
      )}
    </>
  );
}
