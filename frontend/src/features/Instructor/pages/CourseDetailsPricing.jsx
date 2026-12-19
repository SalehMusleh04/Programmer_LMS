import { useEffect, useState } from "react";
import { Link, useNavigate, useParams } from "react-router-dom";
import { createCourse, fetchCategories, fetchCourse, updateCourse, uploadCourseThumbnail } from "../api/coursesApi";
import CourseThumbnailUploader from "../components/CourseThumbnailUploader";
import useCourseAutosave from "../hooks/useCourseAutosave";
import { youtubeId } from "../components/YouTubePreview";
import "../styles/courses.css";

const empty = { title: "", description: "", category_id: "", level: "beginner", price: "" };
const blankLesson = () => ({ title: "", video_url: "", duration: "" });
const blankSection = () => ({ title: "", lessons: [] });
const payload = (f) => ({ title: f.title, description: f.description, category_id: f.category_id ? Number(f.category_id) : null, level: f.level, ...(f.price === "" ? {} : { price: Number(f.price) }) });

export default function CourseDetailsPricing() {
  const { courseId } = useParams(); const navigate = useNavigate();
  const [form, setForm] = useState(empty), [categories, setCategories] = useState([]), [preview, setPreview] = useState(""), [file, setFile] = useState(null), [thumbError, setThumbError] = useState(""), [courseMeta, setCourseMeta] = useState(null);
  const [sections, setSections] = useState([]);
  const [state, setState] = useState({ loading: Boolean(courseId), saving: false, status: "", error: "", hasUnsavedChanges: false, uploadProgress: null }); const [fieldErrors, setFieldErrors] = useState({});
  useEffect(() => { const c = new AbortController(); fetchCategories(c.signal).then(setCategories).catch(() => {}); if (courseId) fetchCourse(courseId, c.signal).then((x) => { setCourseMeta(x); setForm({ title: x.title || "", description: x.description || "", category_id: String(x.category_id || ""), level: x.level || "beginner", price: x.price ?? "" }); setPreview(x.thumbnail_url || (String(x.thumbnail || "").startsWith("http") ? x.thumbnail : "")); setState((s) => ({ ...s, loading: false })); }).catch(() => setState((s) => ({ ...s, loading: false, error: "Course not found or unavailable." }))); return () => c.abort(); }, [courseId]);
  useEffect(() => () => { if (preview.startsWith("blob:")) URL.revokeObjectURL(preview); }, [preview]);
  const canEdit = !courseId || courseMeta?.can_edit === true;
  const save = async (f) => { if (!courseId || !canEdit || f.title.trim().length < 3) return; const x = await updateCourse(courseId, payload(f)); if (file) { setState((s) => ({ ...s, status: "Uploading thumbnail…", uploadProgress: 0 })); const u = await uploadCourseThumbnail(courseId, file, (uploadProgress) => setState((s) => ({ ...s, uploadProgress }))); setPreview(u.url); setCourseMeta((current) => ({ ...current, thumbnail: u.thumbnail, thumbnail_url: u.url })); setFile(null); setState((s) => ({ ...s, uploadProgress: null })); } setState((s) => ({ ...s, hasUnsavedChanges: false })); return x; };
  useCourseAutosave({ enabled: Boolean(courseId) && canEdit, values: form, save, onSaving: () => setState((s) => ({ ...s, status: "Saving…" })), onSaved: () => setState((s) => ({ ...s, status: "Saved", hasUnsavedChanges: false })), onFailed: (e) => setState((s) => ({ ...s, status: "Save failed", error: e.response?.data?.message || "Autosave failed. Use Save draft to retry." })) });
  const change = (e) => { setForm((f) => ({ ...f, [e.target.name]: e.target.value })); setState((s) => ({ ...s, hasUnsavedChanges: true, error: "" })); };
  const updateSection = (sectionIndex, key, value) => setSections((current) => current.map((section, index) => index === sectionIndex ? { ...section, [key]: value } : section));
  const updateLesson = (sectionIndex, lessonIndex, key, value) => setSections((current) => current.map((section, index) => index === sectionIndex ? { ...section, lessons: section.lessons.map((lesson, i) => i === lessonIndex ? { ...lesson, [key]: value } : lesson) } : section));
  const addSection = () => setSections((current) => [...current, blankSection()]);
  const markCurriculumDirty = () => setState((s) => ({ ...s, hasUnsavedChanges: true, error: "" }));
  const submit = async (e) => {
    e.preventDefault(); if (!canEdit) return;
    for (const [sectionIndex, section] of sections.entries()) {
      if (!section.title.trim()) { setState((s) => ({ ...s, error: `Add a title for section ${sectionIndex + 1}.` })); return; }
      for (const [lessonIndex, lesson] of section.lessons.entries()) {
        if (!lesson.title.trim() || !youtubeId(lesson.video_url)) { setState((s) => ({ ...s, error: `Check the title and YouTube URL for lesson ${lessonIndex + 1} in section ${sectionIndex + 1}.` })); return; }
      }
    }
    setState((s) => ({ ...s, saving: true, error: "" })); setFieldErrors({});
    let createdCourse = null;
    try {
      const data = payload(form);
      const x = courseId ? await updateCourse(courseId, data) : await createCourse({ ...data, sections: sections.map((section) => ({ title: section.title.trim(), lessons: section.lessons.map((lesson) => ({ title: lesson.title.trim(), type: "video", video_url: lesson.video_url.trim(), duration: lesson.duration === "" ? null : Number(lesson.duration) })) })) });
      if (!courseId) createdCourse = x;
      const targetId = courseId || x.id;
      if (file && targetId) {
        setState((s) => ({ ...s, status: "Uploading thumbnail…", uploadProgress: 0 }));
        const u = await uploadCourseThumbnail(targetId, file, (uploadProgress) => setState((s) => ({ ...s, uploadProgress })));
        setPreview(u.url); setCourseMeta((current) => ({ ...current, thumbnail: u.thumbnail, thumbnail_url: u.url })); setFile(null);
      }
      setState((s) => ({ ...s, saving: false, status: "Saved", hasUnsavedChanges: false, uploadProgress: null }));
      if (!courseId && targetId) navigate(`/instructor/courses/${targetId}/edit`, { replace: true });
    } catch (error) {
      setState((s) => ({ ...s, saving: false, status: createdCourse ? "Course and curriculum saved" : "Save failed", error: createdCourse ? "The course and lessons were saved, but the thumbnail upload failed. Continue editing the saved draft and retry the image." : error.response?.data?.message || "Please review the form and try again.", uploadProgress: null }));
      setFieldErrors(error.response?.data?.errors || {});
      if (createdCourse?.id) { setCourseMeta({ ...createdCourse, can_edit: true }); navigate(`/instructor/courses/${createdCourse.id}/edit`, { replace: true }); }
      if (file && courseMeta?.thumbnail_url) setPreview(courseMeta.thumbnail_url);
    }
  };
  if (state.loading) return <div className="instructor-state">Loading course details…</div>;
  return <div className="instructor-page course-editor"><header className="page-heading"><div><Link to="/instructor/courses" onClick={(event) => { if (state.hasUnsavedChanges && !window.confirm("Leave this page and discard unsaved changes?")) event.preventDefault(); }}>← My Courses</Link><small>COURSE DETAILS &amp; PRICING</small><h1>{courseId ? courseMeta?.revision_version ? `Edit revision ${courseMeta.revision_version}` : courseMeta?.status === "published" ? "Published course" : "Edit draft course" : "Create a course"}</h1><p>{courseId ? courseMeta?.can_edit ? "Draft details save automatically. Manage sections and lessons in the curriculum builder." : "This approved or submitted content is read-only." : "Enter the course details, then add sections and YouTube lessons before saving the draft."}</p></div><span className="save-status" aria-live="polite">{state.uploadProgress !== null ? `Uploading thumbnail ${state.uploadProgress}%` : state.status}</span></header>
    {state.error && <div className="instructor-state error" role="alert">{state.error}</div>}{courseId && <p className="instructor-panel"><Link to={`/instructor/courses/${courseId}/submit`}>{courseMeta?.revision_status === "pending" ? "View pending review" : courseMeta?.can_edit ? "Check readiness and submit" : "Start or view course revision"} →</Link></p>}
    <form onSubmit={submit} className="course-form"><fieldset disabled={!canEdit || state.saving} className="course-editor-fieldset"><section className="instructor-panel"><h2>Basic information</h2><label>Course title<input name="title" value={form.title} onChange={change} required minLength="3" maxLength="160" autoFocus />{fieldErrors.title && <small className="field-error">{fieldErrors.title[0]}</small>}</label><label>Description<textarea name="description" value={form.description} onChange={change} rows="7" /></label><div className="form-grid"><label>Category<select name="category_id" value={form.category_id} onChange={change}><option value="">Choose category later</option>{categories.map((x) => <option value={x.id} key={x.id}>{x.name}</option>)}</select></label><label>Level<select name="level" value={form.level} onChange={change}><option value="beginner">Beginner</option><option value="intermediate">Intermediate</option><option value="advanced">Advanced</option></select></label></div></section>
      {!courseId && <section className="instructor-panel create-curriculum"><div className="panel-heading"><div><h2>Sections &amp; video lessons</h2><p>Add the course structure now. Each video lesson needs its YouTube link.</p></div><button type="button" onClick={() => { addSection(); markCurriculumDirty(); }}>＋ Add section</button></div>{sections.length === 0 && <p className="empty-state">No sections yet. You can add them now or save the draft and continue later.</p>}{sections.map((section, sectionIndex) => <article className="create-section-card" key={sectionIndex}><div className="create-section-title"><label>Section {sectionIndex + 1} title<input value={section.title} onChange={(event) => { updateSection(sectionIndex, "title", event.target.value); markCurriculumDirty(); }} placeholder="e.g. JavaScript fundamentals" /></label><button type="button" className="danger-text" onClick={() => { setSections((current) => current.filter((_, index) => index !== sectionIndex)); markCurriculumDirty(); }}>Remove section</button></div>{section.lessons.map((lesson, lessonIndex) => <div className="create-lesson-card" key={lessonIndex}><div className="panel-heading"><strong>Lesson {lessonIndex + 1}</strong><button type="button" className="danger-text" onClick={() => { updateSection(sectionIndex, "lessons", section.lessons.filter((_, index) => index !== lessonIndex)); markCurriculumDirty(); }}>Remove lesson</button></div><label>Lesson title<input value={lesson.title} onChange={(event) => { updateLesson(sectionIndex, lessonIndex, "title", event.target.value); markCurriculumDirty(); }} placeholder="e.g. Variables and data types" /></label><label>YouTube URL<input type="url" value={lesson.video_url} onChange={(event) => { updateLesson(sectionIndex, lessonIndex, "video_url", event.target.value); markCurriculumDirty(); }} placeholder="https://youtu.be/..." /><small className="form-help">Set video visibility to Unlisted in YouTube Studio before pasting the link.</small></label><label>Duration in minutes<input type="number" min="0" value={lesson.duration} onChange={(event) => { updateLesson(sectionIndex, lessonIndex, "duration", event.target.value); markCurriculumDirty(); }} /></label></div>)}<button type="button" onClick={() => { updateSection(sectionIndex, "lessons", [...section.lessons, blankLesson()]); markCurriculumDirty(); }}>＋ Add YouTube lesson</button></article>)}</section>}
      {courseId && <section className="instructor-panel"><h2>Course curriculum</h2><p>Manage sections, YouTube lessons, and their order in the curriculum builder.</p><Link className="primary-action" to={`/instructor/courses/${courseId}/curriculum`}>Open curriculum builder →</Link></section>}
      <section className="instructor-panel"><h2>Course thumbnail</h2><CourseThumbnailUploader value={preview} error={thumbError} onChange={(f, error) => { setThumbError(error); if (f) { setFile(f); setPreview(URL.createObjectURL(f)); setState((s) => ({ ...s, hasUnsavedChanges: true })); } else if (error) { setFile(null); setPreview(courseMeta?.thumbnail_url || ""); } }} /></section><section className="instructor-panel"><h2>Pricing</h2><p className="form-help">One-time purchase in USD. Existing students receive lifetime access.</p><label>Price (USD)<input type="number" name="price" min="0" max="999999.99" step="0.01" value={form.price} onChange={change} placeholder="0.00" />{fieldErrors.price && <small className="field-error">{fieldErrors.price[0]}</small>}</label></section><div className="form-actions"><Link to="/instructor/courses" onClick={(event) => { if (state.hasUnsavedChanges && !window.confirm("Leave this page and discard unsaved changes?")) event.preventDefault(); }}>Cancel</Link><button className="primary-action" disabled={state.saving || !canEdit}>{state.uploadProgress !== null ? `Uploading ${state.uploadProgress}%` : state.saving ? "Saving…" : "Save draft"}</button></div></fieldset></form></div>;
}
