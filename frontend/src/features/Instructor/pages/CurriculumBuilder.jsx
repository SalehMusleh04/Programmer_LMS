import { useCallback, useEffect, useState } from "react";
import { Link, useParams } from "react-router-dom";
import { createLesson, createSection, deleteLesson, deleteSection, fetchCurriculum, reorderLessons, reorderSections, updateLesson, updateSection } from "../api/coursesApi";
import "../styles/courses.css";
import { youtubeId } from "../components/YouTubePreview";

const blankLesson = { title: "", type: "video", video_url: "", content: "", duration: "" };

export default function CurriculumBuilder() {
  const { courseId } = useParams();
  const [course, setCourse] = useState(null);
  const [open, setOpen] = useState({});
  const [editor, setEditor] = useState(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");

  const load = useCallback(async (signal) => {
    try {
      const result = await fetchCurriculum(courseId, signal);
      if (!signal?.aborted) { setCourse(result); setError(""); }
      return result;
    } catch (requestError) {
      if (!signal?.aborted) setError(requestError.response?.data?.message || "Unable to load curriculum.");
      return null;
    }
  }, [courseId]);

  useEffect(() => {
    const controller = new AbortController();
    load(controller.signal);
    return () => controller.abort();
  }, [load]);

  const mutate = async (action, message) => {
    if (busy) return;
    setBusy(true); setError(""); setSuccess("");
    try {
      await action();
      const fresh = await load();
      if (fresh) setSuccess(message);
    } catch (requestError) {
      const validation = Object.values(requestError.response?.data?.errors || {}).flat().join(" ");
      setError(validation || requestError.response?.data?.message || "The change could not be saved.");
    } finally { setBusy(false); }
  };

  const editable = course?.can_edit === true;
  const openNewSection = () => { setError(""); setEditor({ kind: "section", id: null, title: "" }); };
  const openSection = (section) => { setError(""); setEditor({ kind: "section", id: section.id, title: section.title }); };
  const openNewLesson = (section) => { setError(""); setEditor({ kind: "lesson", id: null, sectionId: section.id, form: { ...blankLesson } }); };
  const openLesson = (lesson) => { setError(""); setEditor({ kind: "lesson", id: lesson.id, sectionId: lesson.section_id, form: { ...blankLesson, ...lesson, duration: lesson.duration ?? "" } }); };

  const saveEditor = async (event) => {
    event.preventDefault();
    if (!editor || busy) return;
    if (editor.kind === "lesson" && editor.form.type === "video" && !youtubeId(editor.form.video_url)) {
      setError("Enter a valid YouTube watch, share, embed, or Shorts URL.");
      return;
    }
    if (editor.kind === "lesson" && editor.form.type === "reading" && !editor.form.content.trim()) {
      setError("Add the reading content before saving this lesson.");
      return;
    }
    setBusy(true); setError(""); setSuccess("");
    try {
      if (editor.kind === "section") {
        const title = editor.title.trim();
        if (editor.id) await updateSection(editor.id, title); else await createSection(courseId, title);
        setSuccess(editor.id ? "Section updated." : "Section added.");
      } else {
        const form = editor.form;
        const data = {
          title: form.title.trim(),
          type: form.type,
          video_url: form.type === "video" ? form.video_url.trim() : null,
          content: form.type === "reading" ? form.content : null,
          duration: form.duration === "" ? null : Number(form.duration),
        };
        if (editor.id) await updateLesson(editor.id, data); else await createLesson(editor.sectionId, data);
        setSuccess(editor.id ? "Lesson updated." : "Lesson added.");
      }
      setEditor(null);
      await load();
    } catch (requestError) {
      const validation = Object.values(requestError.response?.data?.errors || {}).flat().join(" ");
      setError(validation || requestError.response?.data?.message || "The content could not be saved.");
    } finally { setBusy(false); }
  };

  const removeSection = (section) => {
    if (busy || !window.confirm(`Delete section “${section.title}”? Sections with content or learning history are protected.`)) return;
    mutate(() => deleteSection(section.id), "Section deleted.");
  };
  const removeLesson = (lesson) => {
    if (busy || !window.confirm(`Delete lesson “${lesson.title}”? Lessons with quizzes or student history are protected.`)) return;
    mutate(() => deleteLesson(lesson.id), "Lesson deleted.");
  };
  const moveSection = (index, delta) => {
    const sections = [...course.sections];
    const target = index + delta;
    if (target < 0 || target >= sections.length) return;
    [sections[index], sections[target]] = [sections[target], sections[index]];
    mutate(() => reorderSections(courseId, sections.map((item) => item.id)), "Section order saved.");
  };
  const moveLesson = (section, index, delta) => {
    const lessons = [...section.lessons];
    const target = index + delta;
    if (target < 0 || target >= lessons.length) return;
    [lessons[index], lessons[target]] = [lessons[target], lessons[index]];
    mutate(() => reorderLessons(section.id, lessons.map((item) => item.id)), "Lesson order saved.");
  };

  if (!course) return <div className={`instructor-state${error ? " error" : ""}`} role={error ? "alert" : "status"}>{error || "Loading curriculum…"} {error && <button onClick={() => load()}>Retry</button>}</div>;
  const lessonCount = course.sections.reduce((total, section) => total + section.lessons.length, 0);

  return <div className="instructor-page curriculum-page">
    <header className="page-heading"><div><Link to={`/instructor/courses/${courseId}/edit`}>← Course details</Link><small>CURRICULUM BUILDER</small><h1>{course.title}</h1><p>{editable ? "Organize sections and save video or reading lessons." : "Approved or submitted curriculum is read-only."}</p></div>{editable && <button className="primary-action" onClick={openNewSection} disabled={busy}>＋ Add section</button>}</header>
    <div className="curriculum-summary"><span><strong>{course.sections.length}</strong> Sections</span><span><strong>{lessonCount}</strong> Lessons</span><span className="draft-pill">{course.revision_version ? `Revision ${course.revision_version} · ${course.revision_status}` : course.status}</span></div>
    {error && <div className="instructor-state error" role="alert">{error}</div>}{success && <div className="instructor-state success" role="status">{success}</div>}
    {!course.sections.length ? <div className="instructor-panel curriculum-empty"><h2>{editable ? "Start your curriculum" : "No sections in this version"}</h2>{editable && <><p>Add a section, then place its lessons inside it.</p><button className="primary-action" onClick={openNewSection} disabled={busy}>Add your first section</button></>}</div> : <div className="section-list">{course.sections.map((section, sectionIndex) => <section className="curriculum-section" key={section.id}>
      <div className="section-header"><button className="expand-button" onClick={() => setOpen((current) => ({ ...current, [section.id]: !current[section.id] }))} aria-expanded={open[section.id] !== false}>{open[section.id] === false ? "＋" : "−"}</button><div className="section-title"><span>SECTION {sectionIndex + 1}</span><h2>{section.title}</h2><small>{section.lessons.length} lessons</small></div>{editable && <div className="section-actions"><button onClick={() => moveSection(sectionIndex, -1)} disabled={sectionIndex === 0 || busy} aria-label="Move section up">↑</button><button onClick={() => moveSection(sectionIndex, 1)} disabled={sectionIndex === course.sections.length - 1 || busy} aria-label="Move section down">↓</button><button onClick={() => openSection(section)} disabled={busy}>Edit</button><button className="danger-text" onClick={() => removeSection(section)} disabled={busy}>Delete</button><button className="primary-action small-action" onClick={() => openNewLesson(section)} disabled={busy}>＋ Lesson</button></div>}</div>
      {open[section.id] !== false && <div className="lesson-list">{section.lessons.length ? section.lessons.map((lesson, lessonIndex) => <div className="lesson-row" key={lesson.id}><span className="lesson-index">{lessonIndex + 1}</span><span className="lesson-icon">{lesson.type === "video" ? "▶" : "▤"}</span><div className="lesson-row-main"><strong>{lesson.title}</strong><small>{lesson.type === "video" ? "YouTube video" : "Reading"}{lesson.duration ? ` · ${lesson.duration} min` : ""}</small>{lesson.type === "reading" && lesson.content && <p>{lesson.content.length > 180 ? `${lesson.content.slice(0, 180)}…` : lesson.content}</p>}</div>{editable && <div className="lesson-actions"><button onClick={() => moveLesson(section, lessonIndex, -1)} disabled={lessonIndex === 0 || busy} aria-label="Move lesson up">↑</button><button onClick={() => moveLesson(section, lessonIndex, 1)} disabled={lessonIndex === section.lessons.length - 1 || busy} aria-label="Move lesson down">↓</button><button onClick={() => openLesson(lesson)} disabled={busy}>Edit</button><button className="danger-text" onClick={() => removeLesson(lesson)} disabled={busy}>Delete</button></div>}</div>) : <div className="lesson-empty">No lessons in this section yet. {editable && <button onClick={() => openNewLesson(section)} disabled={busy}>Add a lesson</button>}</div>}</div>}
    </section>)}</div>}
    <nav className="curriculum-links"><Link to={`/instructor/courses/${courseId}/videos`}>Manage video lessons →</Link><Link to={`/instructor/courses/${courseId}/projects`}>Coding projects →</Link><Link to={`/instructor/courses/${courseId}/resources`}>Resources &amp; files →</Link></nav>

    {editor && <div className="dialog-backdrop" onMouseDown={(event) => { if (event.target === event.currentTarget && !busy) setEditor(null); }}><section className="confirm-dialog curriculum-editor-dialog" role="dialog" aria-modal="true" aria-labelledby="curriculum-editor-title"><h2 id="curriculum-editor-title">{editor.kind === "section" ? (editor.id ? "Edit section" : "New section") : (editor.id ? "Edit lesson" : "New lesson")}</h2>
      <form onSubmit={saveEditor}>
        {editor.kind === "section" ? <label>Section title<input autoFocus required minLength={2} maxLength={160} value={editor.title} onChange={(event) => setEditor((current) => ({ ...current, title: event.target.value }))} /></label> : <>
          <label>Lesson title<input autoFocus required minLength={2} maxLength={160} value={editor.form.title} onChange={(event) => setEditor((current) => ({ ...current, form: { ...current.form, title: event.target.value } }))} /></label>
          <label>Lesson type<select value={editor.form.type} onChange={(event) => setEditor((current) => ({ ...current, form: { ...current.form, type: event.target.value } }))}><option value="video">YouTube video</option><option value="reading">Reading</option></select></label>
          {editor.form.type === "video" ? <><label>YouTube Unlisted URL<input type="url" required value={editor.form.video_url || ""} placeholder="https://youtu.be/..." onChange={(event) => setEditor((current) => ({ ...current, form: { ...current.form, video_url: event.target.value } }))} /></label><small className="form-help">Set visibility to Unlisted in YouTube Studio. The link may still be shared outside the LMS.</small></> : <label>Reading content<textarea required minLength={1} rows={8} value={editor.form.content || ""} onChange={(event) => setEditor((current) => ({ ...current, form: { ...current.form, content: event.target.value } }))} /></label>}
          <label>Duration in minutes (optional)<input type="number" min={0} max={100000} value={editor.form.duration} onChange={(event) => setEditor((current) => ({ ...current, form: { ...current.form, duration: event.target.value } }))} /></label>
        </>}
        <div className="form-actions"><button type="button" disabled={busy} onClick={() => setEditor(null)}>Cancel</button><button className="primary-action" disabled={busy}>{busy ? "Saving…" : "Save"}</button></div>
      </form>
    </section></div>}
  </div>;
}
