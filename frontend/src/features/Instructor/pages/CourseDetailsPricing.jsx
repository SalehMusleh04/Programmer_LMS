import { useEffect, useState } from "react";
import { Link, useLocation, useNavigate, useParams } from "react-router-dom";
import { createCourse, fetchCategories, fetchCourse, updateCourse, uploadCourseThumbnail } from "../api/coursesApi";
import CourseThumbnailUploader from "../components/CourseThumbnailUploader";
import useCourseAutosave from "../hooks/useCourseAutosave";
import { youtubeId } from "../components/YouTubePreview";
import "../styles/aiQuiz.css";
import "../styles/courses.css";

const empty = { title: "", description: "", category_id: "", level: "beginner", price: "" };
const blankLesson = () => ({ title: "", video_url: "", duration: "" });
const blankSection = () => ({ title: "", lessons: [] });
const payload = (f) => ({ title: f.title, description: f.description, category_id: f.category_id ? Number(f.category_id) : null, level: f.level, ...(f.price === "" ? {} : { price: Number(f.price) }) });

export default function CourseDetailsPricing() {
  const { courseId } = useParams(); const navigate = useNavigate(); const location = useLocation();
  const [activeTab, setActiveTab] = useState("details");
  const [toast, setToast] = useState(location.state?.courseToast || null);
  const [form, setForm] = useState(empty), [categories, setCategories] = useState([]), [preview, setPreview] = useState(""), [file, setFile] = useState(null), [thumbError, setThumbError] = useState(""), [courseMeta, setCourseMeta] = useState(null);
  const [sections, setSections] = useState([]);
  const [state, setState] = useState({ loading: Boolean(courseId), saving: false, status: "", error: "", hasUnsavedChanges: false, uploadProgress: null }); const [fieldErrors, setFieldErrors] = useState({});
  const showToast = (type, title, message) => setToast({ type, title, message, id: Date.now() });
  useEffect(() => { if (!toast) return undefined; const timer = window.setTimeout(() => setToast(null), 5500); return () => window.clearTimeout(timer); }, [toast]);
  useEffect(() => { if (!location.state?.courseToast) return; setToast(location.state.courseToast); navigate(location.pathname, { replace: true, state: null }); }, [location.key]);
  useEffect(() => {
    const controller = new AbortController();

    fetchCategories(controller.signal)
      .then((data) => {
        if (!controller.signal.aborted) setCategories(data);
      })
      .catch(() => {
        // Categories are optional to loading the course itself.
      });

    if (courseId) {
      fetchCourse(courseId, controller.signal)
        .then((course) => {
          if (controller.signal.aborted) return;
          setCourseMeta(course);
          setForm({
            title: course.title || "",
            description: course.description || "",
            category_id: String(course.category_id || ""),
            level: course.level || "beginner",
            price: course.price ?? "",
          });
          setPreview(
            course.thumbnail_url ||
              (String(course.thumbnail || "").startsWith("http") ? course.thumbnail : ""),
          );
          setState((current) => ({ ...current, loading: false, error: "" }));
        })
        .catch((error) => {
          // React StrictMode intentionally aborts the first effect during its
          // development remount. That cancellation must not look like a 404.
          if (controller.signal.aborted || error.code === "ERR_CANCELED") return;

          const message = "We couldn’t load this course. Check that it still exists and try again.";
          setState((current) => ({ ...current, loading: false, error: message }));
          showToast("error", "Course unavailable", message);
        });
    }

    return () => controller.abort();
  }, [courseId]);
  useEffect(() => () => { if (preview.startsWith("blob:")) URL.revokeObjectURL(preview); }, [preview]);
  const canEdit = !courseId || courseMeta?.can_edit === true;
  const save = async (f) => { if (!courseId || !canEdit || f.title.trim().length < 3) return; const x = await updateCourse(courseId, payload(f)); if (file) { setState((s) => ({ ...s, status: "Uploading thumbnail…", uploadProgress: 0 })); const u = await uploadCourseThumbnail(courseId, file, (uploadProgress) => setState((s) => ({ ...s, uploadProgress }))); setPreview(u.url); setCourseMeta((current) => ({ ...current, thumbnail: u.thumbnail, thumbnail_url: u.url })); setFile(null); setState((s) => ({ ...s, uploadProgress: null })); } setState((s) => ({ ...s, hasUnsavedChanges: false })); return x; };
  useCourseAutosave({ enabled: Boolean(courseId) && canEdit, values: form, save, onSaving: () => setState((s) => ({ ...s, status: "Saving…" })), onSaved: () => setState((s) => ({ ...s, status: "Saved", hasUnsavedChanges: false })), onFailed: (e) => { const message = e.response?.data?.message || "Autosave failed. Use Save draft to retry."; setState((s) => ({ ...s, status: "Save failed", error: message })); showToast("error", "Couldn’t save changes", message); } });
  const change = (e) => { setForm((f) => ({ ...f, [e.target.name]: e.target.value })); setFieldErrors((errors) => ({ ...errors, [e.target.name]: undefined })); setState((s) => ({ ...s, hasUnsavedChanges: true, error: "" })); };
  const updateSection = (sectionIndex, key, value) => setSections((current) => current.map((section, index) => index === sectionIndex ? { ...section, [key]: value } : section));
  const updateLesson = (sectionIndex, lessonIndex, key, value) => setSections((current) => current.map((section, index) => index === sectionIndex ? { ...section, lessons: section.lessons.map((lesson, i) => i === lessonIndex ? { ...lesson, [key]: value } : lesson) } : section));
  const clearFieldError = (key) => setFieldErrors((current) => ({ ...current, [key]: undefined }));
  const addSection = () => setSections((current) => [...current, blankSection()]);
  const markCurriculumDirty = () => { setFieldErrors((current) => Object.fromEntries(Object.entries(current).filter(([key]) => !key.startsWith("sections.")))); setState((s) => ({ ...s, hasUnsavedChanges: true, error: "" })); };
  const jumpToTab = (tab) => {
    setActiveTab(tab);
    document.getElementById(`course-${tab}`)?.scrollIntoView({ behavior: "smooth", block: "start" });
  };
  const submit = async (e) => {
    e.preventDefault(); if (!canEdit) return;
    const validation = {};
    const title = form.title.trim();
    if (title.length < 3) validation.title = "Enter a course title with at least 3 characters.";
    else if (title.length > 160) validation.title = "Course title must be 160 characters or fewer.";
    if (form.price !== "") {
      const price = Number(form.price);
      if (!Number.isFinite(price) || price < 0 || price > 999999.99) validation.price = "Enter a price from $0 to $999,999.99.";
    }
    for (const [sectionIndex, section] of sections.entries()) {
      if (!section.title.trim()) validation[`sections.${sectionIndex}.title`] = `Enter a name for section ${sectionIndex + 1}.`;
      for (const [lessonIndex, lesson] of section.lessons.entries()) {
        if (!lesson.title.trim()) validation[`sections.${sectionIndex}.lessons.${lessonIndex}.title`] = "Enter a title for this lesson.";
        if (!youtubeId(lesson.video_url)) validation[`sections.${sectionIndex}.lessons.${lessonIndex}.video_url`] = "Enter a valid YouTube watch, share, Shorts, or embed URL.";
      }
    }
    if (Object.keys(validation).length) {
      setFieldErrors(validation);
      setState((s) => ({ ...s, error: "Review the highlighted fields and try again." }));
      showToast("error", "A few details need attention", "Review the highlighted fields before saving your course.");
      const firstKey = Object.keys(validation)[0];
      document.querySelector(`[data-field="${firstKey}"]`)?.scrollIntoView({ behavior: "smooth", block: "center" });
      return;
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
      if (!courseId && targetId) navigate(`/instructor/courses/${targetId}/edit`, { replace: true, state: { courseToast: { type: "success", title: "Course created", message: "Your course draft and curriculum are saved." } } });
      else showToast("success", "Changes saved", "Your course details have been updated.");
    } catch (error) {
      const validationMessage = Object.values(error.response?.data?.errors || {}).flat()[0];
      const serverErrors = error.response?.data?.errors || {};
      const message = createdCourse ? "The course and lessons were saved, but the thumbnail upload failed. Retry the image from the saved draft." : validationMessage || error.response?.data?.message || "We couldn’t save your course. Please try again.";
      setState((s) => ({ ...s, saving: false, status: createdCourse ? "Course and curriculum saved" : "Save failed", error: message, uploadProgress: null }));
      setFieldErrors(serverErrors);
      showToast("error", createdCourse ? "Draft saved, image upload failed" : validationMessage ? "Review the course details" : "Couldn’t save the course", message);
      if (createdCourse?.id) { setCourseMeta({ ...createdCourse, can_edit: true }); navigate(`/instructor/courses/${createdCourse.id}/edit`, { replace: true, state: { courseToast: { type: "error", title: "Draft saved, image upload failed", message } } }); }
      if (file && courseMeta?.thumbnail_url) setPreview(courseMeta.thumbnail_url);
    }
  };
  if (state.loading) return <div className="quiz-workspace"><div className="q-panel q-pad">Loading course details…</div></div>;
  const tabs = [ ["details", "Course details"], ["curriculum", "Curriculum"], ["thumbnail", "Thumbnail"], ["pricing", "Pricing"] ];
  const validationMessages = Object.values(fieldErrors).flat().filter(Boolean);
  return <div className="quiz-workspace course-editor-workspace">
    {toast && <div className={`course-toast ${toast.type}`} role={toast.type === "error" ? "alert" : "status"} aria-live={toast.type === "error" ? "assertive" : "polite"}><span className="course-toast-icon" aria-hidden="true">{toast.type === "success" ? "✓" : "!"}</span><div><strong>{toast.title}</strong><p>{toast.message}</p></div><button type="button" aria-label="Dismiss message" onClick={() => setToast(null)}>×</button></div>}
    <header className="q-heading"><div><Link className="q-back" to="/instructor/courses" onClick={(event) => { if (state.hasUnsavedChanges && !window.confirm("Leave this page and discard unsaved changes?")) event.preventDefault(); }}>My Courses</Link><h1>{courseId ? courseMeta?.revision_version ? `Edit revision ${courseMeta.revision_version}` : courseMeta?.status === "published" ? "Published course" : "Edit draft course" : "Create a course"}</h1><p>{courseId ? courseMeta?.can_edit ? "Update the course details and manage its curriculum." : "This approved or submitted content is read-only." : "Set up the course, add sections and YouTube lessons, then save your draft."}</p></div><span className="q-status course-save-status" role="status">{state.uploadProgress !== null ? `Uploading thumbnail ${state.uploadProgress}%` : state.status || (state.hasUnsavedChanges ? "Unsaved changes" : "Draft")}</span></header>
    {state.error && <div className="course-validation-summary" role="alert"><strong>Please review the course information</strong><p>{state.error}</p>{validationMessages.length > 0 && <ul>{validationMessages.map((message, index) => <li key={`${index}-${message}`}>{message}</li>)}</ul>}</div>}
    {courseId && <div className="q-panel q-pad course-review-link"><Link to={`/instructor/courses/${courseId}/submit`}>{courseMeta?.revision_status === "pending" ? "View pending review" : courseMeta?.can_edit ? "Check readiness and submit" : "Start or view course revision"}</Link></div>}
    <nav className="q-panel q-toolbar q-tabs course-editor-tabs" aria-label="Course sections">{tabs.map(([tab, label]) => <button type="button" className={activeTab === tab ? "active" : ""} aria-pressed={activeTab === tab} key={tab} onClick={() => jumpToTab(tab)}>{label}</button>)}</nav>
    <form noValidate onSubmit={submit} className="course-form course-editor-form"><fieldset disabled={!canEdit || state.saving} className="course-editor-fieldset">
      <section id="course-details" className="q-panel q-pad create-course-panel"><header className="course-panel-heading"><span>01</span><div><h2>Course details</h2><p>Give students a clear overview of what they will learn.</p></div></header><label>Course title<input data-field="title" name="title" value={form.title} onChange={change} maxLength="160" autoFocus aria-invalid={Boolean(fieldErrors.title)} aria-describedby={fieldErrors.title ? "course-title-error" : undefined} />{fieldErrors.title && <small id="course-title-error" className="field-error">{fieldErrors.title}</small>}</label><label>Description<textarea name="description" value={form.description} onChange={change} rows="6" placeholder="Describe the skills and topics covered in this course." /></label><div className="form-grid"><label>Category<select name="category_id" value={form.category_id} onChange={change}><option value="">Choose category later</option>{categories.map((x) => <option value={x.id} key={x.id}>{x.name}</option>)}</select></label><label>Level<select name="level" value={form.level} onChange={change}><option value="beginner">Beginner</option><option value="intermediate">Intermediate</option><option value="advanced">Advanced</option></select></label></div></section>
      <section id="course-curriculum" className="q-panel q-pad create-course-panel create-curriculum"><header className="course-panel-heading"><span>02</span><div><h2>Sections &amp; lessons</h2><p>{courseId ? "Organize the course into sections and video lessons." : "Add sections and lessons now, or save the draft and continue later."}</p></div>{!courseId && <button className="q-btn small" type="button" onClick={() => { addSection(); markCurriculumDirty(); }}>＋ Add section</button>}</header>
        {courseId ? <div className="course-curriculum-link"><p>Manage sections, YouTube lessons, and their order in the curriculum builder.</p><Link className="q-btn" to={`/instructor/courses/${courseId}/curriculum`}>Open curriculum builder</Link></div> : <>{sections.length === 0 && <p className="course-empty-hint">No sections yet. You can add them now or save a draft and continue later.</p>}{sections.map((section, sectionIndex) => { const sectionKey = `sections.${sectionIndex}.title`; return <article className="create-section-card" key={sectionIndex}><div className="create-section-title"><label>Section {sectionIndex + 1} title<input data-field={sectionKey} value={section.title} onChange={(event) => { updateSection(sectionIndex, "title", event.target.value); clearFieldError(sectionKey); markCurriculumDirty(); }} placeholder="e.g. JavaScript fundamentals" aria-invalid={Boolean(fieldErrors[sectionKey])} />{fieldErrors[sectionKey] && <small className="field-error">{fieldErrors[sectionKey]}</small>}</label><button type="button" className="danger-text" onClick={() => { setSections((current) => current.filter((_, index) => index !== sectionIndex)); markCurriculumDirty(); }}>Remove section</button></div>{section.lessons.map((lesson, lessonIndex) => { const lessonTitleKey = `sections.${sectionIndex}.lessons.${lessonIndex}.title`; const lessonUrlKey = `sections.${sectionIndex}.lessons.${lessonIndex}.video_url`; return <div className="create-lesson-card" key={lessonIndex}><div className="panel-heading"><strong>Lesson {lessonIndex + 1}</strong><button type="button" className="danger-text" onClick={() => { updateSection(sectionIndex, "lessons", section.lessons.filter((_, index) => index !== lessonIndex)); markCurriculumDirty(); }}>Remove lesson</button></div><label>Lesson title<input data-field={lessonTitleKey} value={lesson.title} onChange={(event) => { updateLesson(sectionIndex, lessonIndex, "title", event.target.value); clearFieldError(lessonTitleKey); markCurriculumDirty(); }} placeholder="e.g. Variables and data types" aria-invalid={Boolean(fieldErrors[lessonTitleKey])} />{fieldErrors[lessonTitleKey] && <small className="field-error">{fieldErrors[lessonTitleKey]}</small>}</label><label>YouTube URL<input data-field={lessonUrlKey} type="url" value={lesson.video_url} onChange={(event) => { updateLesson(sectionIndex, lessonIndex, "video_url", event.target.value); clearFieldError(lessonUrlKey); markCurriculumDirty(); }} placeholder="https://youtu.be/..." aria-invalid={Boolean(fieldErrors[lessonUrlKey])} /><small className="form-help">Set video visibility to Unlisted in YouTube Studio before pasting the link.</small>{fieldErrors[lessonUrlKey] && <small className="field-error">{fieldErrors[lessonUrlKey]}</small>}</label><label>Duration in minutes<input type="number" min="0" value={lesson.duration} onChange={(event) => { updateLesson(sectionIndex, lessonIndex, "duration", event.target.value); markCurriculumDirty(); }} /></label></div>; })}<button className="q-btn small" type="button" onClick={() => { updateSection(sectionIndex, "lessons", [...section.lessons, blankLesson()]); markCurriculumDirty(); }}>＋ Add YouTube lesson</button></article>; })}</>}
      </section>
      <section id="course-thumbnail" className="q-panel q-pad create-course-panel"><header className="course-panel-heading"><span>03</span><div><h2>Course thumbnail</h2><p>Choose an image that represents your course.</p></div></header><CourseThumbnailUploader value={preview} error={thumbError} onChange={(f, error) => { setThumbError(error); if (f) { setFile(f); setPreview(URL.createObjectURL(f)); setState((s) => ({ ...s, hasUnsavedChanges: true })); } else if (error) { setFile(null); setPreview(courseMeta?.thumbnail_url || ""); showToast("error", "Thumbnail not accepted", error); } }} /></section>
      <section id="course-pricing" className="q-panel q-pad create-course-panel"><header className="course-panel-heading"><span>04</span><div><h2>Pricing</h2><p>Set a one-time price. Students keep lifetime access after purchase.</p></div></header><label>Price (USD)<input data-field="price" type="number" name="price" min="0" max="999999.99" step="0.01" value={form.price} onChange={change} placeholder="0.00" aria-invalid={Boolean(fieldErrors.price)} />{fieldErrors.price && <small className="field-error">{fieldErrors.price}</small>}</label></section>
      <div className="course-editor-footer"><Link className="q-btn" to="/instructor/courses" onClick={(event) => { if (state.hasUnsavedChanges && !window.confirm("Leave this page and discard unsaved changes?")) event.preventDefault(); }}>Cancel</Link><button className="q-btn primary" disabled={state.saving || !canEdit}>{state.uploadProgress !== null ? `Uploading ${state.uploadProgress}%` : state.saving ? "Saving…" : "Save draft"}</button></div>
    </fieldset></form>
  </div>;
}
