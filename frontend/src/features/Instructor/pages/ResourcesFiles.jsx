import { useEffect, useState } from "react";
import { Link, useParams } from "react-router-dom";
import api from "../../../api/axios";
import "../styles/courses.css";

const empty = { title: "", description: "", section_id: "", lesson_id: "", kind: "file", url: "" };

export default function ResourcesFiles({ student = false }) {
  const { courseId } = useParams();
  return <Library key={courseId} courseId={courseId} student={student} />;
}

function Library({ courseId, student }) {
  const base = (student ? "" : "/instructor") + "/courses/" + courseId + "/resources";
  const [library, setLibrary] = useState(null);
  const [form, setForm] = useState(null);
  const [file, setFile] = useState(null);
  const [filter, setFilter] = useState("all");
  const [busy, setBusy] = useState(false);
  const [progress, setProgress] = useState(null);
  const [message, setMessage] = useState("");
  useEffect(() => {
    const controller = new AbortController();
    api.get(base, { signal: controller.signal }).then(r => setLibrary(r.data)).catch(() => {
      if (!controller.signal.aborted) setMessage("Could not load course resources.");
    });
    return () => controller.abort();
  }, [base]);
  const editable = !student && library?.course.can_edit === true;
  const change = e => setForm({ ...form, [e.target.name]: e.target.value });
  function open(item) {
    setForm(item ? { ...empty, ...item, kind: item.filename ? "file" : "link" } : { ...empty });
    setFile(null);
    setMessage("");
    setProgress(null);
  }
  async function save(event) {
    event.preventDefault();
    if (busy) return;
    setBusy(true);
    const payload = new FormData();
    for (const key of Object.keys(empty)) {
      if (key !== "url" || form.kind === "link") payload.append(key, form[key] ?? "");
    }
    if (file) payload.append("file", file);
    if (form.id) payload.append("_method", "PATCH");
    try {
      const { data } = await api.post(form.id ? base + "/" + form.id : base, payload, {
        onUploadProgress: e => setProgress(e.total ? Math.round(100 * e.loaded / e.total) : null)
      });
      setLibrary(current => ({ ...current, resources: [data, ...current.resources.filter(r => r.id !== data.id)] }));
      setForm(null);
      setMessage("Resource saved.");
    } catch (err) {
      setMessage(Object.values(err.response?.data?.errors || {}).flat().join(" ") || "Save failed. Check access and try again.");
    } finally { setBusy(false); }
  }
  async function remove(item) {
    if (busy || !window.confirm("Delete “" + item.title + "” from this course?")) return;
    setBusy(true);
    try {
      await api.delete(base + "/" + item.id);
      setLibrary(current => ({ ...current, resources: current.resources.filter(r => r.id !== item.id) }));
      if (form?.id === item.id) setForm(null);
      setMessage("Resource deleted.");
    } catch { setMessage("This resource could not be deleted."); }
    finally { setBusy(false); }
  }
  async function download(item) {
    try {
      const { data } = await api.get(base + "/" + item.id + "/download", { responseType: "blob" });
      const link = document.createElement("a");
      link.href = URL.createObjectURL(data);
      link.download = item.filename;
      link.click();
      setTimeout(() => URL.revokeObjectURL(link.href), 30000);
    } catch { setMessage("Download unavailable. Check your course access."); }
  }
  if (!library) return <p role="status">{message || "Loading resources…"}</p>;
  const selectedSection = library.sections.find(s => s.id === Number(form?.section_id));
  return <section className="instructor-page">
    <header className="page-heading"><div>
      {!student && <Link to={`/instructor/courses/${courseId}/curriculum`}>← Curriculum Builder</Link>}
      <h2>Resources &amp; files</h2><p>{library.course.title} · {library.course.revision_version ? `revision ${library.course.revision_version}` : library.course.status} · {library.resources.length} resources</p>
    </div>{editable && <button className="primary-action" disabled={busy} onClick={() => open(null)}>Add resource</button>}</header>
    <p role="status">{message}</p>
    {form && <form className="course-form instructor-panel" onSubmit={save}><fieldset disabled={busy}>
      <legend>{form.id ? "Edit resource" : "Add resource"}</legend>
      <label>Title<input name="title" required maxLength={160} value={form.title} onChange={change}/></label>
      <label>Description<textarea name="description" value={form.description || ""} onChange={change}/></label>
      <label>Resource type<select disabled={!!form.id} value={form.kind} onChange={e => {setForm({...form, kind:e.target.value}); setFile(null);}}>
        <option value="file">Uploaded file</option><option value="link">External link</option></select></label>
      {form.kind === "link" ? <label>Web address<input name="url" type="url" pattern="https?://.+" required value={form.url || ""} onChange={change}/></label> :
        <label>{form.id ? (form.file_available ? "Replace file (optional)" : "Replace missing file") : "Choose file"}<input type="file" accept=".pdf,.txt,.zip,.docx,.pptx,.py" required={!form.id || !form.file_available} onChange={e => setFile(e.target.files[0])}/>
          {file && <small>{file.name} · {Math.ceil(file.size/1024)} KB · {file.type || "File"}</small>}</label>}
      <label>Section<select value={form.section_id || ""} onChange={e => setForm({...form, section_id:e.target.value, lesson_id:""})}>
        <option value="">Whole course</option>{library.sections.map(s => <option key={s.id} value={s.id}>{s.title}</option>)}</select></label>
      {selectedSection && <label>Lesson<select name="lesson_id" value={form.lesson_id || ""} onChange={change}>
        <option value="">Whole section</option>{selectedSection.lessons.map(l => <option key={l.id} value={l.id}>{l.title}</option>)}</select></label>}
      <div className="form-actions"><button type="button" onClick={() => setForm(null)}>Cancel</button>
        <button className="primary-action">{busy ? "Saving… " + (progress ?? "") : "Save resource"}</button></div>
    </fieldset></form>}
    <label className="course-filters">Show <select value={filter} onChange={e => setFilter(e.target.value)}>
      <option value="all">All resources</option><option value="file">Files</option><option value="link">External links</option></select></label>
    {library.resources.filter(r => filter === "all" || filter === (r.filename ? "file" : "link")).map(r => {
      const section = library.sections.find(s => s.id === r.section_id);
      const lesson = section?.lessons.find(l => l.id === r.lesson_id);
      return <article className="instructor-panel" key={r.id}><small>{[section?.title || "Whole course", lesson?.title].filter(Boolean).join(" / ")}</small>
        <h3>{r.title}</h3><p>{r.description}</p><p>{r.filename ? r.filename + " · " + Math.ceil(r.bytes/1024) + " KB" : "External link"} · {new Date(r.created_at).toLocaleDateString()}</p>
        <div className="form-actions">{r.filename && r.file_available ? <button onClick={() => download(r)}>Download</button> : r.filename ? <span role="status">File unavailable · replace or remove it before submitting</span> : <a href={r.url} target="_blank" rel="noopener noreferrer">Open link ↗</a>}
        {editable && <><button disabled={busy} onClick={() => open(r)}>Edit</button><button disabled={busy} onClick={() => remove(r)}>Delete</button></>}</div></article>;
    })}
    {!library.resources.length && <p className="instructor-panel">This course has no resources yet.</p>}
  </section>;
}
