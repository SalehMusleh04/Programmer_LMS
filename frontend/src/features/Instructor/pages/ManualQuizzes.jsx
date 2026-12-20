import { useEffect, useState } from "react";
import { Link, Route, Routes, useLocation, useNavigate, useParams } from "react-router-dom";
import { deleteManualQuiz, getManualQuiz, listManualQuizzes, saveManualQuiz, setManualQuizPublished } from "../api/manualQuizzesApi";
import { getCourses, getSources } from "../api/quizzesApi";
import { errorMessage, useAIQuiz } from "../hooks/useAIQuiz";
import { quizPath } from "../quizConfig";
import { LoadState, QuizBack, QuizStatus, SectionTitle } from "../components/QuizUI";
import "../styles/aiQuiz.css";

const blankQuestion = () => ({ question_text: "", type: "mcq", explanation: "", correct_option: 0,
  options: [{ option_text: "" }, { option_text: "" }, { option_text: "" }, { option_text: "" }] });
const loadList = (_, signal) => listManualQuizzes(signal);
const loadCourses = (_, signal) => getCourses(signal);
const loadQuiz = (id, signal) => getManualQuiz(id, signal);
const iso = value => value ? new Date(value).toISOString() : null;

function ManualQuizLibrary() {
  const request = useAIQuiz(loadList);
  const { state } = useLocation();
  return <>
    <QuizBack />
    <div className="q-heading"><div><h1>Manual quizzes</h1><p>Write fixed multiple-choice and true/false questions. New quizzes publish as soon as you save.</p></div>
      <Link className="q-btn primary" to={quizPath + "/manual/new"}>Create manual quiz</Link></div>
    {state?.notice && <p role="status" className="q-notice">{state.notice}</p>}
    <LoadState request={request} />
    {request.data && <section className="q-panel q-library">
      {!request.data.data.length ? <div className="q-empty"><h2>No manual quizzes yet</h2><p>Create a quiz and place it at course, section, or lesson level.</p></div> :
        <ul className="q-list">{request.data.data.map(quiz => <li key={quiz.id}>
          <div className="q-title-cell"><Link to={quizPath + "/manual/" + quiz.id + "/edit"}>{quiz.title}</Link>
            <small>{quiz.quizzable_type} · {quiz.quizzable?.title} · ID {quiz.quizzable_id}</small></div>
          <span>{quiz.questions_count} questions</span><span>{quiz.attempts_count} attempts</span><QuizStatus published={quiz.is_published} />
          <div className="q-actions"><Link className="q-btn small" to={quizPath + "/manual/" + quiz.id + "/edit"}>Edit</Link>
            <button className="q-btn small" onClick={async () => { await setManualQuizPublished(quiz.id, !quiz.is_published); request.retry(); }}>
              {quiz.is_published ? "Unpublish" : "Publish"}
            </button>
            {quiz.attempts_count === 0 && <button className="q-btn small danger" onClick={async () => {
              if (window.confirm("Delete this manual quiz?")) { await deleteManualQuiz(quiz.id); request.retry(); }
            }}>Delete</button>}</div>
        </li>)}</ul>}
    </section>}
  </>;
}

function ManualQuizEditor() {
  const { quizId } = useParams();
  const editing = Boolean(quizId);
  const courses = useAIQuiz(loadCourses);
  const quizRequest = useAIQuiz(loadQuiz, editing ? quizId : null);
  const [form, setForm] = useState({ title: "", course_id: "", quizzable_type: "course", section_id: "", lesson_id: "",
    difficulty: "medium", pass_score: 60, duration_minutes: 30, max_attempts: 1, total_marks: 100,
    available_from: "", available_until: "", questions: [blankQuestion()] });
  const [error, setError] = useState("");
  const [saving, setSaving] = useState(false);
  const navigate = useNavigate();
  const courseSources = useAIQuiz(getSources, form.course_id && form.quizzable_type !== "course" ? form.course_id : null);
  const selectedCourse = courses.data?.find(course => String(course.id) === String(form.course_id));
  const sections = courseSources.data?.sections ?? [];
  const selectedSection = sections.find(section => String(section.id) === String(form.section_id));

  useEffect(() => {
    const quiz = quizRequest.data;
    if (!quiz) return;
    const source = quiz.quizzable;
    const section = quiz.quizzable_type === "section" ? source : quiz.quizzable_type === "lesson" ? source.section : null;
    const course = quiz.quizzable_type === "course" ? source : section?.course;
    setForm({
      title: quiz.title, course_id: String(course?.canonical_course_id ?? course?.id ?? ""),
      quizzable_type: quiz.quizzable_type, section_id: String(section?.id ?? ""),
      lesson_id: quiz.quizzable_type === "lesson" ? String(source.id) : "", difficulty: quiz.difficulty,
      pass_score: quiz.pass_score, duration_minutes: quiz.duration_minutes, max_attempts: quiz.max_attempts,
      total_marks: quiz.total_marks, available_from: quiz.available_from?.slice(0, 16) ?? "",
      available_until: quiz.available_until?.slice(0, 16) ?? "",
      questions: quiz.questions.map(question => ({ question_text: question.question_text, type: question.type,
        explanation: question.explanation ?? "", correct_option: question.options.findIndex(option => option.is_correct),
        options: question.options.map(option => ({ option_text: option.option_text })) })),
    });
  }, [quizRequest.data]);

  function update(key, value) { setError(""); setForm(current => ({ ...current, [key]: value })); }
  function updateQuestion(index, fields) { setForm(current => ({ ...current, questions: current.questions.map((q, i) => i === index ? { ...q, ...fields } : q) })); }
  function updateOption(qi, oi, value) {
    setForm(current => ({ ...current, questions: current.questions.map((q, i) => i === qi ? {
      ...q, options: q.options.map((option, j) => j === oi ? { option_text: value } : option),
    } : q) }));
  }

  async function submit(event) {
    event.preventDefault();
    if (saving || !selectedCourse) return;
    const sourceId = form.quizzable_type === "course" ? selectedCourse.quiz_source_id ?? selectedCourse.id
      : form.quizzable_type === "section" ? form.section_id
        : selectedSection?.lessons?.find(lesson => String(lesson.id) === String(form.lesson_id))?.id;
    if (!sourceId) return setError("Choose a valid course, section, or lesson from the active student version.");
    if (!form.questions.every(question => question.question_text.trim() && question.options.every(option => option.option_text.trim()))) {
      return setError("Complete every question and answer option before saving.");
    }
    setSaving(true); setError("");
    try {
      const payload = {
        title: form.title.trim(), course_id: Number(form.course_id), quizzable_type: form.quizzable_type,
        quizzable_id: Number(sourceId), difficulty: form.difficulty, pass_score: Number(form.pass_score),
        duration_minutes: Number(form.duration_minutes), max_attempts: Number(form.max_attempts),
        total_marks: Number(form.total_marks), available_from: iso(form.available_from), available_until: iso(form.available_until),
        questions: form.questions.map(question => ({ ...question, explanation: question.explanation.trim() || null })),
      };
      const saved = await saveManualQuiz(editing ? quizId : null, payload);
      navigate(quizPath + "/manual", { replace: true, state: { notice: saved.is_published
        ? "Quiz published successfully! Your students can now access it."
        : "Quiz changes saved. It remains unpublished." } });
    } catch (err) { setError(errorMessage(err)); setSaving(false); }
  }

  if (editing && !quizRequest.data) return <><QuizBack /><LoadState request={quizRequest} /></>;
  const locked = Boolean(quizRequest.data?.attempts_count);
  return <>
    <QuizBack />
    <div className="q-heading"><div><h1>{editing ? "Edit manual quiz" : "Create manual quiz"}</h1>
      <p>Saving publishes this quiz immediately to enrolled students on the selected course version.</p></div></div>
    <LoadState request={courses} />
    {courses.data && <form className="q-columns" onSubmit={submit}>
      <fieldset className="q-stack" disabled={saving || locked}>
        <section className="q-panel q-pad"><SectionTitle icon="book">Quiz placement</SectionTitle>
          <label className="q-field">Quiz title<input required maxLength={255} value={form.title} onChange={e => update("title", e.target.value)} /></label>
          <label className="q-field">Course<select required value={form.course_id} onChange={e => setForm(current => ({ ...current, course_id: e.target.value, section_id: "", lesson_id: "" }))}>
            <option value="">Choose a course</option>{courses.data.map(c => <option key={c.id} value={c.id} disabled={!c.quiz_source_editable}>{c.title} · ID {c.id}</option>)}
          </select></label>
          <label className="q-field">Placement<select value={form.quizzable_type} onChange={e => setForm(current => ({ ...current, quizzable_type: e.target.value, section_id: "", lesson_id: "" }))}>
            <option value="course">Course</option><option value="section">Section</option><option value="lesson">Lesson</option>
          </select></label>
          {form.quizzable_type !== "course" && <>
            <LoadState request={courseSources} />
            {courseSources.data && <label className="q-field">Section<select required value={form.section_id} onChange={e => { update("section_id", e.target.value); update("lesson_id", ""); }}>
              <option value="">Choose a section</option>{sections.map(section => <option key={section.id} value={section.id}>{section.title} · ID {section.id}</option>)}
            </select></label>}
          </>}
          {form.quizzable_type === "lesson" && selectedSection && <label className="q-field">Lesson<select required value={form.lesson_id} onChange={e => update("lesson_id", e.target.value)}>
            <option value="">Choose a lesson</option>{selectedSection.lessons.map(lesson => <option key={lesson.id} value={lesson.id}>{lesson.title} · ID {lesson.id}</option>)}
          </select></label>}
          {locked && <p className="q-help">Questions and settings are locked because students have attempts, preserving existing results.</p>}
        </section>
        <section className="q-panel q-pad"><SectionTitle icon="sliders">Rules</SectionTitle>
          <div className="q-fields">
            <label className="q-field">Difficulty<select value={form.difficulty} onChange={e => update("difficulty", e.target.value)}><option>easy</option><option>medium</option><option>hard</option></select></label>
            <label className="q-field">Total marks<input type="number" min="1" max="999999" value={form.total_marks} onChange={e => update("total_marks", e.target.value)} /></label>
            <label className="q-field">Pass score (%)<input type="number" min="0" max="100" value={form.pass_score} onChange={e => update("pass_score", e.target.value)} /></label>
            <label className="q-field">Duration (minutes)<input type="number" min="1" max="1440" value={form.duration_minutes} onChange={e => update("duration_minutes", e.target.value)} /></label>
            <label className="q-field">Max attempts<input type="number" min="1" max="100" value={form.max_attempts} onChange={e => update("max_attempts", e.target.value)} /></label>
            <label className="q-field">Opens<input type="datetime-local" value={form.available_from} onChange={e => update("available_from", e.target.value)} /></label>
            <label className="q-field">Closes<input type="datetime-local" value={form.available_until} onChange={e => update("available_until", e.target.value)} /></label>
          </div>
        </section>
        <section className="q-panel q-pad"><SectionTitle icon="list">Questions · {form.questions.length}</SectionTitle>
          {form.questions.map((question, qi) => <article className="q-panel q-pad" key={qi}>
            <div className="q-fields"><label className="q-field">Question {qi + 1}<textarea required maxLength={10000} value={question.question_text} onChange={e => updateQuestion(qi, { question_text: e.target.value })} /></label>
              <label className="q-field">Type<select value={question.type} onChange={e => updateQuestion(qi, { type: e.target.value, correct_option: e.target.value === "true_false" ? 0 : question.correct_option, options: e.target.value === "true_false" ? [{ option_text: "True" }, { option_text: "False" }] : question.options.length === 2 ? [...question.options, { option_text: "" }, { option_text: "" }] : question.options })}>
                <option value="mcq">Multiple choice</option><option value="true_false">True / False</option>
              </select></label></div>
            <p className="q-help">Select the correct answer</p>
            {question.options.map((option, oi) => <label className="q-field q-manual-option" key={oi}>
              <input type="radio" name={`correct-${qi}`} checked={question.correct_option === oi} onChange={() => updateQuestion(qi, { correct_option: oi })} />
              <input required maxLength={255} value={option.option_text} onChange={e => updateOption(qi, oi, e.target.value)} />
            </label>)}
            <label className="q-field">Explanation (optional)<textarea maxLength={5000} value={question.explanation} onChange={e => updateQuestion(qi, { explanation: e.target.value })} /></label>
            {form.questions.length > 1 && <button className="q-btn danger small" type="button" onClick={() => update("questions", form.questions.filter((_, i) => i !== qi))}>Remove question</button>}
          </article>)}
          <button className="q-btn" type="button" disabled={form.questions.length >= 100} onClick={() => update("questions", [...form.questions, blankQuestion()])}>Add question</button>
        </section>
      </fieldset>
      <aside className="q-panel q-pad q-preview">{error && <p className="q-alert" role="alert">{error}</p>}
        <p>{form.questions.length} questions · Published immediately after save</p>
        <button className="q-btn primary" disabled={saving || locked || courseSources.loading}>{saving ? "Saving…" : "Save & publish quiz"}</button>
      </aside>
    </form>}
  </>;
}

export default function ManualQuizzes() {
  return <Routes>
    <Route index element={<ManualQuizLibrary />} />
    <Route path="new" element={<ManualQuizEditor />} />
    <Route path=":quizId/edit" element={<ManualQuizEditor />} />
  </Routes>;
}
