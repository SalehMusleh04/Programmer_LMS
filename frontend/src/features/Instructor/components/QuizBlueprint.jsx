import { useRef, useState } from "react";
import { RefreshCw, Sparkles } from "lucide-react";
import { generateBlueprint, getBlueprint, getSources } from "../api/quizzesApi";
import { errorMessage, useAIQuiz } from "../hooks/useAIQuiz";
import { questionTypes } from "../quizConfig";
import { LoadState, SectionTitle } from "./QuizUI";

const statusLabels = {
  not_generated: "Content ready",
  missing_content: "Check content",
  stale: "Out of date",
  ready: "Saved",
};

function generationError(error) {
  switch (error.response?.status) {
    case 429: return "Generation limit reached. Wait before trying again.";
    case 502: return "Gemini returned an incomplete or invalid blueprint. Try again.";
    case 503: return "Generation is unavailable. Try again later or check the server configuration.";
    case undefined: return "Could not confirm the result. Check the saved blueprint before trying again.";
    default: return errorMessage(error);
  }
}

function Objectives({ plan, courseId, expanded }) {
  const [start, setStart] = useState(0);
  const sources = useAIQuiz(getSources, courseId);
  const lessons = sources.data?.sections.flatMap(section => section.lessons) ?? [];
  const titles = new Map(lessons.map(lesson => [lesson.id, lesson.title]));
  const size = 5;
  const count = plan.slots.length;
  return <details className="q-objectives" open={expanded}>
    <summary>Learning objectives · {count} {count === 1 ? "question" : "questions"} · {plan.total_marks} {plan.total_marks === 1 ? "mark" : "marks"}</summary>
    {count > size && <div className="q-page">
      <span aria-live="polite">{start + 1}–{Math.min(start + size, count)} of {count}</span>
      <div className="q-actions">
        <button className="q-btn small" disabled={!start} onClick={() => setStart(start - size)}>Previous</button>
        <button className="q-btn small" disabled={start + size >= count} onClick={() => setStart(start + size)}>Next</button>
      </div>
    </div>}
    <ol start={start + 1}>
      {plan.slots.slice(start, start + size).map(slot => (
        <li key={slot.order}>
          <span className="q-slot-number">{slot.order}</span>
          <div>
            <strong dir="auto">{slot.topic}</strong>
            <p dir="auto">{slot.objective}</p>
            {courseId && <small>{slot.lesson_ids.map(id => titles.get(id) || "Lesson #" + id).join(" · ")}</small>}
          </div>
          <span className="q-slot-type">{questionTypes[slot.type]}</span>
          <strong className="q-slot-marks">{slot.marks} {slot.marks === 1 ? "mark" : "marks"}</strong>
        </li>
      ))}
    </ol>
  </details>;
}

function BlueprintContent({ initial, courseId, refresh, quiz, onPublish, publishing }) {
  const [result, setResult] = useState(initial);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const dialog = useRef(null);
  const { status, content, blueprint } = result;
  const skipped = content.lessons_without_text;

  async function generate() {
    if (busy || !content.ready) return;
    dialog.current.close();
    setBusy(true);
    setError("");
    try {
      setResult(await generateBlueprint(result.quiz_id, status === "ready"));
    } catch (err) {
      setError(generationError(err));
    } finally {
      setBusy(false);
    }
  }

  return <>
    <div className="q-plan-header">
      <div>
        <div className="q-plan-title">
          <SectionTitle icon="quiz">Quiz blueprint</SectionTitle>
          <span className="q-status" data-status={status} role="status">
            {busy ? "Generating…" : statusLabels[status]}
          </span>
        </div>
        <p className="q-help">
          {content.included_lessons} {content.included_lessons === 1 ? "lesson" : "lessons"} included
          {" · "}{content.characters.toLocaleString()} characters
          {blueprint && <> · Saved <time dateTime={blueprint.generated_at}>{new Date(blueprint.generated_at)
            .toLocaleString(undefined, { dateStyle: "medium", timeStyle: "short" })}</time></>}
        </p>
      </div>
      <div className="q-actions">
        <button className="q-btn" disabled={busy} aria-label="Check content and reload blueprint"
          title="Check content and reload blueprint" onClick={refresh}><RefreshCw size={16} aria-hidden="true" /></button>
        {content.ready && <button className={blueprint ? "q-btn" : "q-btn primary"} disabled={busy}
          onClick={() => blueprint ? dialog.current.showModal() : generate()}>
          <Sparkles size={17} aria-hidden="true" />
          {busy ? "Generating…" : blueprint ? "Regenerate" : status === "stale" ? "Update blueprint" : "Generate blueprint"}
        </button>}
      </div>
    </div>
    {content.issue && <p className="q-plan-warning">{content.issue}</p>}
    {skipped > 0 && content.ready && <p className="q-plan-warning">
      {skipped} {skipped === 1 ? "lesson was" : "lessons were"} skipped because the text was empty.
    </p>}
    {status === "stale" && <p className="q-plan-warning">Lesson content changed. Update the blueprint to use the latest material.</p>}
    {content.ready && !blueprint && <p>Gemini will use the selected lesson text to plan a topic and learning objective for each question.</p>}
    {error && <div className="q-alert" role="alert">{error} <button onClick={refresh}>Check saved blueprint</button></div>}
    {blueprint && <Objectives key={blueprint.generated_at} plan={blueprint} courseId={courseId} expanded={result !== initial} />}
    {status === "ready" && !quiz.is_published && <div className="q-publish-review">
      <p>Review the learning objectives above. Publishing makes this quiz available to students enrolled in this course version.</p>
      <button className="q-btn primary" type="button" disabled={publishing || busy}
        onClick={onPublish}>
        {publishing ? "Publishing…" : "I reviewed the blueprint · Publish quiz"}
      </button>
    </div>}
    {status === "ready" && blueprint?.reviewed_at && !quiz.is_published &&
      <p className="q-help">This reviewed blueprint is ready to publish.</p>}
    <dialog ref={dialog} className="q-dialog" role="alertdialog" aria-labelledby="regenerate-title" aria-describedby="regenerate-description">
      <h2 id="regenerate-title">Replace this blueprint?</h2>
      <p id="regenerate-description">Gemini will use the selected lesson text again. A successful generation replaces the saved topics and objectives and uses another request from your quota.</p>
      <div className="q-actions">
        <button className="q-btn" onClick={() => dialog.current.close()}>Cancel</button>
        <button className="q-btn primary" onClick={generate}>Regenerate blueprint</button>
      </div>
    </dialog>
  </>;
}

export default function QuizBlueprint({ quiz, courseId, onPublish, publishing }) {
  const request = useAIQuiz(getBlueprint, quiz.id);
  return <section className="q-panel q-pad q-plan" aria-label="Quiz blueprint">
    <LoadState request={request} />
    {request.data && <BlueprintContent key={quiz.id + ":" + quiz.is_published} initial={request.data} refresh={request.retry}
      quiz={quiz} onPublish={onPublish} publishing={publishing}
      courseId={quiz.quizzable_type === "lesson" ? null : courseId} />}
  </section>;
}
