import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import CourseThumbnail from "../../../components/course/CourseThumbnail";
import { fetchInstructorOverview } from "../api/overviewApi";
import "../styles/instructor.css";

export default function Overview() {
  const [state, setState] = useState({ loading: true, data: null, error: false });

  useEffect(() => {
    const controller = new AbortController();
    fetchInstructorOverview(controller.signal)
      .then((data) => setState({ loading: false, data, error: false }))
      .catch((error) => {
        if (error.name !== "CanceledError" && error.name !== "AbortError") {
          setState({ loading: false, data: null, error: true });
        }
      });
    return () => controller.abort();
  }, []);

  if (state.loading) return <div className="instructor-state">Loading your overview…</div>;
  if (state.error) return <div className="instructor-state error">We couldn’t load your overview. <button onClick={() => window.location.reload()}>Retry</button></div>;

  const { instructor, total, published, draft, students, sales, recent } = state.data;
  return <div className="instructor-page">
    <header className="instructor-welcome"><small>INSTRUCTOR WORKSPACE</small><h1>Welcome, {instructor.name}</h1><p>Track your courses, learners, and confirmed course sales.</p></header>
    <section className="instructor-stats" aria-label="Course overview">
      <Stat label="Total courses" value={total} /><Stat label="Published" value={published} /><Stat label="Drafts" value={draft} /><Stat label="Unique students" value={students} />
    </section>
    <section className="instructor-panel"><div className="panel-heading"><div><h2>Recent courses</h2><p>Courses owned by your instructor account.</p></div><Link to="/instructor/courses">View all</Link></div>
      {recent.length ? <div className="course-grid">{recent.map((course) => <article className="course-card" key={course.id}><CourseThumbnail src={course.thumbnail_url} title={course.title} className="instructor-course-thumbnail" placeholderClassName="instructor-course-thumbnail-placeholder"/><small>{course.category?.name || "Uncategorized"}</small><h3>{course.title}</h3><span className="course-status">{course.status}</span><p>{course.enrollments_count} enrolled · {course.reviews_avg_rating ? Number(course.reviews_avg_rating).toFixed(1) + " ★" : "Unrated"}</p></article>)}</div> : <p className="empty-state">Your course library is empty. Create a course draft when the Course Builder is available.</p>}
    </section>
    <section className="instructor-panel"><div className="panel-heading"><div><h2>Gross paid sales</h2><p>Confirmed payments grouped by currency.</p></div></div>{sales.length ? <div className="sales-list">{sales.map((sale) => <div key={sale.currency}><strong>{sale.currency} {Number(sale.gross).toFixed(2)}</strong><span>{sale.sales} paid purchases</span></div>)}</div> : <p className="empty-state">No confirmed paid sales yet.</p>}</section>
  </div>;
}

function Stat({ label, value }) {
  return <article className="stat-card"><small>{label}</small><strong>{value}</strong></article>;
}
