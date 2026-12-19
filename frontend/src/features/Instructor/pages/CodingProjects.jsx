import { useEffect, useState } from "react";
import { Link, useParams } from "react-router-dom";
import {
  createProject,
  deleteProject,
  fetchProjects,
  updateProject,
} from "../api/coursesApi";
import "../styles/courses.css";

const empty = {
  title: "",
  description: "",
  instructions: "",
  requirements: "",
  deliverables: "",
  difficulty: "beginner",
  estimated_minutes: "",
  starter_repository_url: "",
  reference_urls: [],
};
export default function CodingProjects() {
  const { courseId } = useParams();
  const [data, setData] = useState(null);
  const [form, setForm] = useState(empty);
  const [editing, setEditing] = useState(null);
  const [state, setState] = useState({
    loading: true,
    saving: false,
    error: "",
    success: "",
  });
  const load = () =>
    fetchProjects(courseId)
      .then(setData)
      .catch((e) =>
        setState((s) => ({
          ...s,
          error: e.response?.data?.message || "Unable to load coding projects.",
        })),
      )
      .finally(() => setState((s) => ({ ...s, loading: false })));
  useEffect(() => {
    load();
  }, [courseId]);
  const change = (e) =>
    setForm((f) => ({ ...f, [e.target.name]: e.target.value }));
  const submit = async (e) => {
    e.preventDefault();
    setState((s) => ({ ...s, saving: true, error: "", success: "" }));
    try {
      const result = editing
        ? await updateProject(courseId, editing.id, form)
        : await createProject(courseId, form);
      setData((d) => ({
        ...d,
        projects: editing
          ? d.projects.map((p) => (p.id === result.id ? result : p))
          : [result, ...d.projects],
      }));
      setEditing(null);
      setForm(empty);
      setState((s) => ({
        ...s,
        saving: false,
        success: editing ? "Project updated." : "Project created.",
      }));
    } catch (e2) {
      setState((s) => ({
        ...s,
        saving: false,
        error:
          e2.response?.data?.message || "Please review the project fields.",
      }));
    }
  };
  const edit = (project) => {
    setEditing(project);
    setForm({
      ...empty,
      ...project,
      estimated_minutes: project.estimated_minutes || "",
    });
    setState((s) => ({ ...s, success: "", error: "" }));
  };
  const remove = async (project) => {
    if (!window.confirm(`Delete “${project.title}”?`)) return;
    try {
      await deleteProject(courseId, project.id);
      setData((d) => ({
        ...d,
        projects: d.projects.filter((p) => p.id !== project.id),
      }));
    } catch (e) {
      setState((s) => ({
        ...s,
        error: e.response?.data?.message || "Project could not be deleted.",
      }));
    }
  };
  if (state.loading)
    return <div className="instructor-state">Loading coding projects…</div>;
  if (!data) return <div className="instructor-state error">{state.error}</div>;
  const editable = data.course.can_edit === true;
  return (
    <div className="instructor-page projects-page">
      <header className="page-heading">
        <div>
          <Link to={`/instructor/courses/${courseId}/curriculum`}>
            ← Curriculum Builder
          </Link>{" "}
          <Link to={`/instructor/courses/${courseId}/submissions`}>
            View student submissions
          </Link>
          <small>CODING PROJECTS</small>
          <h1>{data.course.title}</h1>
          <p>
            {editable
              ? "Design hands-on programming work for this course revision."
              : "Approved or submitted project content is read-only."}
          </p>
        </div>
        <span className="draft-pill">
          {editable
            ? `${data.projects.length} projects · editable`
            : `${data.projects.length} projects · read only`}
        </span>
      </header>
      {state.error && (
        <div className="instructor-state error">{state.error}</div>
      )}
      {state.success && (
        <div className="instructor-state success">{state.success}</div>
      )}
      <div className="project-workspace">
        <section className="project-list">
          <div className="instructor-panel">
            <div className="video-list-heading">
              <h2>Projects</h2>
              {editable && (
                <button
                  className="primary-action small-action"
                  onClick={() => {
                    setEditing(null);
                    setForm(empty);
                  }}
                >
                  ＋ New project
                </button>
              )}
            </div>
            {data.projects.length ? (
              data.projects.map((p) => (
                <article className="project-card" key={p.id}>
                  <div>
                    <span className="project-kicker">
                      {p.difficulty || "Project"}
                    </span>
                    <h3>{p.title}</h3>
                    <p>{p.description || "No description added yet."}</p>
                    <small>
                      {p.estimated_minutes
                        ? `${p.estimated_minutes} minutes`
                        : "Time not specified"}
                      {p.section ? ` · ${p.section.title}` : ""}
                    </small>
                  </div>
                  {editable && (
                    <div className="project-actions">
                      <button onClick={() => edit(p)}>Edit</button>
                      <button className="danger-text" onClick={() => remove(p)}>
                        Delete
                      </button>
                    </div>
                  )}
                </article>
              ))
            ) : (
              <div className="curriculum-empty">
                <h2>
                  {editable
                    ? "Create your first project"
                    : "No projects in this version"}
                </h2>
                {editable && (
                  <>
                    <p>
                      Give students a practical challenge connected to this
                      course.
                    </p>
                    <button
                      className="primary-action"
                      onClick={() => {
                        setEditing(null);
                        setForm(empty);
                      }}
                    >
                      Create project
                    </button>
                  </>
                )}
              </div>
            )}
          </div>
        </section>
        {editable && (
          <section className="instructor-panel project-form-panel">
            <h2>{editing ? "Edit project" : "New coding project"}</h2>
            <form onSubmit={submit}>
              <label>
                Project title
                <input
                  name="title"
                  value={form.title}
                  onChange={change}
                  minLength="3"
                  maxLength="160"
                  required
                />
              </label>
              <label>
                Description
                <textarea
                  name="description"
                  value={form.description}
                  onChange={change}
                  rows="3"
                />
              </label>
              <label>
                Instructions
                <textarea
                  name="instructions"
                  value={form.instructions}
                  onChange={change}
                  rows="5"
                />
              </label>
              <div className="form-grid">
                <label>
                  Difficulty
                  <select
                    name="difficulty"
                    value={form.difficulty}
                    onChange={change}
                  >
                    <option value="beginner">Beginner</option>
                    <option value="intermediate">Intermediate</option>
                    <option value="advanced">Advanced</option>
                  </select>
                </label>
                <label>
                  Estimated minutes
                  <input
                    type="number"
                    name="estimated_minutes"
                    value={form.estimated_minutes}
                    onChange={change}
                    min="1"
                  />
                </label>
              </div>
              <label>
                Functional requirements
                <textarea
                  name="requirements"
                  value={form.requirements}
                  onChange={change}
                  rows="4"
                />
              </label>
              <label>
                Expected deliverables
                <textarea
                  name="deliverables"
                  value={form.deliverables}
                  onChange={change}
                  rows="4"
                />
              </label>
              <label>
                Starter repository URL
                <input
                  type="url"
                  name="starter_repository_url"
                  value={form.starter_repository_url}
                  onChange={change}
                  placeholder="https://github.com/..."
                />
              </label>
              <div className="form-actions">
                <button
                  type="button"
                  onClick={() => {
                    setEditing(null);
                    setForm(empty);
                  }}
                >
                  Clear
                </button>
                <button className="primary-action" disabled={state.saving}>
                  {state.saving
                    ? "Saving…"
                    : editing
                      ? "Save changes"
                      : "Create project"}
                </button>
              </div>
            </form>
          </section>
        )}
      </div>
    </div>
  );
}
