import { useSearchParams } from "react-router-dom";
import { Link } from "react-router-dom";
import { useCourses } from "../hooks/useCourses";
import CourseThumbnail from "../../../components/course/CourseThumbnail";
import "../styles/courses.css";

export default function MyCourses() {
  const [params, setParams] = useSearchParams();
  const request = useCourses(Object.fromEntries(params));
  const page = request.data?.courses;
  const update = (key, value) => {
    const next = new URLSearchParams(params);
    if (value) next.set(key, value); else next.delete(key);
    if (key !== "page") next.delete("page");
    setParams(next);
  };

  return <div className="instructor-page"><header className="page-heading"><div><small>COURSE MANAGEMENT</small><h1>My Courses</h1><p>Review your catalog, statuses, and learner activity.</p></div><Link className="primary-action" to="/instructor/courses/new">Create course</Link></header>
    <section className="course-filters"><label>Search<input type="search" value={params.get("search") || ""} onChange={(event) => update("search", event.target.value)} /></label><label>Status<select value={params.get("status") || ""} onChange={(event) => update("status", event.target.value)}><option value="">All statuses</option><option value="draft">Draft</option><option value="published">Published</option></select></label><label>Sort<select value={params.get("sort") || "newest"} onChange={(event) => update("sort", event.target.value)}><option value="newest">Newest</option><option value="oldest">Oldest</option><option value="title">Title</option></select></label></section>
    {request.loading && <div className="instructor-state">Loading your courses…</div>}{request.error && <div className="instructor-state error">We couldn’t load your courses. <button onClick={() => setParams(new URLSearchParams(params))}>Retry</button></div>}
    {page && <section className="instructor-panel"><h2>{page.total} courses</h2>{page.data.length ? <div className="course-grid">{page.data.map((course) => { const review = course.latest_submission; const label = review?.status === "pending" ? "Pending review" : review?.status === "rejected" ? "Rejected" : course.status; return <article className="course-card" key={course.id}><CourseThumbnail src={course.thumbnail_url} title={course.title} className="instructor-course-thumbnail" placeholderClassName="instructor-course-thumbnail-placeholder"/><small>{course.category?.name || "Uncategorized"}</small><h3>{course.title}</h3><span className="course-status">{label}</span><p>{course.level} · {course.enrollments_count} enrolled · {course.reviews_avg_rating ? Number(course.reviews_avg_rating).toFixed(1) + " ★" : "Unrated"}</p>{course.status === "draft" ? <><Link to={`/instructor/courses/${course.id}/edit`}>Edit draft</Link><br/><Link to={`/instructor/courses/${course.id}/submit`}>{review?.status === "pending" ? "View submission" : review?.status === "rejected" ? "Review feedback and resubmit" : "Check readiness and submit"}</Link></> : <><Link to={`/instructor/courses/${course.id}/submit`}>{review?.status === "pending" ? "View pending revision" : "Create or review revision"}</Link><br/><Link to={`/instructor/courses/${course.id}/submissions`}>Student submissions</Link></>}</article>; })}</div> : <p className="empty-state">No courses match the selected filters.</p>}{page.last_page > 1 && <div className="pagination"><button disabled={page.current_page === 1} onClick={() => update("page", page.current_page - 1)}>Previous</button><span>Page {page.current_page} of {page.last_page}</span><button disabled={page.current_page === page.last_page} onClick={() => update("page", page.current_page + 1)}>Next</button></div>}</section>}
  </div>;
}
