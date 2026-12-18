import { useEffect, useState } from "react";
import api from "../../api/axios";

export default function StudentProjects({ courseId, projects, submissions }) {
  const [urls, setUrls] = useState({});
  const [notice, setNotice] = useState({});
  const [saving, setSaving] = useState(null);
  const [resubmitted, setResubmitted] = useState([]);

  useEffect(() => {
    setUrls(Object.fromEntries(submissions.map((item) => [item.project_id, item.submission_url])));
  }, [submissions]);

  async function submit(event, projectId) {
    event.preventDefault();
    setSaving(projectId);
    setNotice({});
    try {
      await api.post(`/courses/${courseId}/projects/${projectId}/submission`, { submission_url: urls[projectId] });
      setResubmitted((items) => [...items, projectId]);
      setNotice({ id: projectId, message: "Submission saved. Waiting for instructor review." });
    } catch (error) {
      setNotice({ id: projectId, message: error.response?.data?.message || "Could not save submission. Please try again." });
    } finally {
      setSaving(null);
    }
  }

  if (!projects.length) return null;
  return <div className="learning-section"><h3>Projects</h3>{projects.map((project) => <details className="student-project" key={project.id}>
    <summary>{project.title}</summary>
    {project.description && <p>{project.description}</p>}
    {project.instructions && <p className="lesson-content">{project.instructions}</p>}
    {project.requirements && <p className="lesson-content">{project.requirements}</p>}
    {project.deliverables && <p className="lesson-content">{project.deliverables}</p>}
    {project.starter_repository_url && <a className="link-more" href={project.starter_repository_url} target="_blank" rel="noreferrer">Starter files</a>}
    <form onSubmit={(event) => submit(event, project.id)}><label>Solution link<input type="url" required pattern="https://.*" value={urls[project.id] || ""} onChange={(event) => setUrls({ ...urls, [project.id]: event.target.value })} placeholder="https://..." /></label><button className="btn btn-teal btn-sm" disabled={saving !== null}>{saving === project.id ? "Saving..." : "Save submission"}</button></form>
    {!resubmitted.includes(project.id) && submissions.find((item) => item.project_id === project.id)?.reviewed_at && <div><strong>Instructor review</strong><p>Grade: {submissions.find((item) => item.project_id === project.id).grade}/100</p><p>{submissions.find((item) => item.project_id === project.id).feedback}</p></div>}
    {notice.id === project.id && <p role="status">{notice.message}</p>}
  </details>)}</div>;
}
