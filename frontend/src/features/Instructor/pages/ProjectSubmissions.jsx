import { useEffect, useState } from "react";
import { Link, useParams } from "react-router-dom";
import api from "../../../api/axios";
import "../styles/courses.css";
import "../styles/submissions.css";

export default function ProjectSubmissions() {
  const { courseId } = useParams();
  const [data, setData] = useState(null);
  const [forms, setForms] = useState({});
  const [error, setError] = useState("");
  const [saving, setSaving] = useState(null);
  const [message, setMessage] = useState("");
  const load = async () => {
    try {
      const result = (await api.get(`/instructor/courses/${courseId}/submissions`)).data;
      setData(result);
      setForms(Object.fromEntries(result.submissions.map((item) => [item.id, { grade: item.grade ?? "", feedback: item.feedback || "" }])));
      setError("");
    } catch (err) { setError(err.response?.data?.message || "Could not load submissions."); }
  };
  useEffect(() => { setData(null); load(); }, [courseId]);
  const submit = async (event, item) => {
    event.preventDefault(); setSaving(item.id); setError(""); setMessage("");
    try {
      await api.patch(`/instructor/courses/${courseId}/submissions/${item.id}`, { ...forms[item.id], submission_url: item.submission_url, updated_at: item.updated_at });
      await load(); setMessage("Review saved.");
    } catch (err) { setError(err.response?.data?.message || "Could not save review."); }
    finally { setSaving(null); }
  };
  return <div className="instructor-page"><header className="page-heading"><div><Link to="/instructor/courses">Back to courses</Link><h1>Project submissions</h1><p>{data?.course.title}</p></div></header>
    {error && <p role="alert" className="instructor-state error">{error}</p>}{message && <p role="status">{message}</p>}
    {!data && !error && <p>Loading submissions...</p>}
    {data && !data.submissions.length && <div className="instructor-panel">No submissions yet.</div>}
    {data?.submissions.map((item) => <article className="instructor-panel submission-card" key={item.id}><h2>{item.project_title}</h2><p>{item.student_name} · {item.reviewed_at ? "Reviewed" : "Awaiting review"}</p><a href={item.submission_url} target="_blank" rel="noreferrer">Open submitted solution</a><form onSubmit={(event) => submit(event, item)}><label>Grade (0–100)<input type="number" min="0" max="100" required value={forms[item.id]?.grade ?? ""} onChange={(event) => setForms({ ...forms, [item.id]: { ...forms[item.id], grade: event.target.value } })} /></label><label>Feedback<textarea maxLength="5000" rows="3" value={forms[item.id]?.feedback || ""} onChange={(event) => setForms({ ...forms, [item.id]: { ...forms[item.id], feedback: event.target.value } })} /></label><button className="primary-action" disabled={saving !== null}>{saving === item.id ? "Saving..." : "Save review"}</button></form></article>)}
  </div>;
}
