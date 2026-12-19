import { useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { archiveCourse, deleteCourse } from "../api/coursesApi";
import { useCourses } from "../hooks/useCourses";
import CourseThumbnail from "../../../components/course/CourseThumbnail";
import "../styles/aiQuiz.css";
import "../styles/courses.css";
import "../styles/myCourses.css";

const statusTabs = [["", "All courses"], ["draft", "Drafts"], ["published", "Published"], ["archived", "Archived"]];

export default function MyCourses() {
  const [params, setParams] = useSearchParams();
  const [reloadKey, setReloadKey] = useState(0);
  const [busyCourse, setBusyCourse] = useState(null);
  const [feedback, setFeedback] = useState(null);
  const request = useCourses(Object.fromEntries(params), reloadKey);
  const page = request.data?.courses;

  const update = (key, value) => {
    const next = new URLSearchParams(params);
    if (value) next.set(key, value); else next.delete(key);
    if (key !== "page") next.delete("page");
    setParams(next);
  };

  const manageCourse = async (course, action) => {
    const deleting = action === "delete";
    const prompt = deleting
      ? `Delete “${course.title}”? This permanently removes the draft and its curriculum. Courses with learners, purchases, reviews, or learning history cannot be deleted.`
      : `Archive “${course.title}”? It will stop appearing for new purchases. Existing students keep their lifetime access.`;
    if (!window.confirm(prompt)) return;

    setBusyCourse(course.id);
    setFeedback(null);
    try {
      if (deleting) await deleteCourse(course.id);
      else await archiveCourse(course.id);
      setFeedback({ type: "success", text: deleting ? "Course deleted." : "Course archived. Existing students retain access." });
      setReloadKey((key) => key + 1);
    } catch (error) {
      setFeedback({ type: "error", text: error.response?.data?.message || (deleting ? "Course could not be deleted." : "Course could not be archived.") });
    } finally {
      setBusyCourse(null);
    }
  };

  return <div className="quiz-workspace instructor-courses-workspace">
    <header className="q-heading">
      <div><h1>My Courses</h1><p>Manage your course drafts, published courses, and learner activity.</p></div>
      <Link className="q-btn primary" to="/instructor/courses/new">＋ Create course</Link>
    </header>

    {feedback && <div className={feedback.type === "success" ? "q-notice" : "q-alert"} role={feedback.type === "success" ? "status" : "alert"}>{feedback.text}</div>}
    {request.error && <div className="q-alert" role="alert">We couldn’t load your courses. <button type="button" onClick={() => setReloadKey((key) => key + 1)}>Retry</button></div>}

    <section className="q-panel q-library" aria-label="Course library">
      <div className="q-toolbar course-toolbar">
        <div className="q-tabs" role="tablist" aria-label="Course status">
          {statusTabs.map(([value, label]) => <button type="button" role="tab" key={value || "all"}
            aria-selected={(params.get("status") || "") === value} aria-pressed={(params.get("status") || "") === value}
            onClick={() => update("status", value)}>{label}</button>)}
        </div>
        <div className="course-filters-inline">
          <label className="q-filter"><span className="sr-only">Search courses</span><input type="search" value={params.get("search") || ""} placeholder="Search courses" onChange={(event) => update("search", event.target.value)} /></label>
          <label className="q-filter"><span className="sr-only">Sort courses</span><select aria-label="Sort courses" value={params.get("sort") || "newest"} onChange={(event) => update("sort", event.target.value)}><option value="newest">Newest</option><option value="oldest">Oldest</option><option value="title">Title</option></select></label>
        </div>
      </div>

      {request.loading && <div className="q-pad" role="status">Loading your courses…</div>}
      {page && <>
        <div className="course-library-summary"><strong>{page.total}</strong> {page.total === 1 ? "course" : "courses"}</div>
        {!page.data.length && <div className="q-empty"><h2>{params.size ? "No matching courses" : "Create your first course"}</h2><p>{params.size ? "Try another status or search term." : "Add a course, organize its lessons, and submit it for review."}</p>{params.size ? <button className="q-btn" type="button" onClick={() => setParams({})}>Show all courses</button> : <Link className="q-btn primary" to="/instructor/courses/new">Create course</Link>}</div>}
        <ul className="course-library-list">
          {page.data.map((course) => {
            const review = course.latest_submission;
            const label = review?.status === "pending" ? "Pending review" : review?.status === "rejected" ? "Needs changes" : course.status;
            const canDelete = course.status === "draft" && !review;
            return <li className="course-library-item" key={course.id}>
              <CourseThumbnail src={course.thumbnail_url} title={course.title} className="course-library-thumb" placeholderClassName="course-library-thumb-placeholder" />
              <div className="course-library-main">
                <small>{course.category?.name || "Uncategorized"}</small>
                <h2>{course.title}</h2>
                <p>{course.level} · {course.enrollments_count} enrolled · {course.reviews_avg_rating ? `${Number(course.reviews_avg_rating).toFixed(1)} ★` : "Unrated"}</p>
                <span className="q-status" data-published={course.status === "published"}>{label}</span>
              </div>
              <div className="course-library-actions">
                {course.status === "draft" && <>
                  <Link className="q-btn small" to={`/instructor/courses/${course.id}/edit`}>Edit draft</Link>
                  <Link className="q-btn small" to={`/instructor/courses/${course.id}/submit`}>{review?.status === "rejected" ? "Review feedback" : "Check & submit"}</Link>
                  {canDelete && <button className="q-btn small danger" type="button" disabled={busyCourse === course.id} onClick={() => manageCourse(course, "delete")}>{busyCourse === course.id ? "Deleting…" : "Delete"}</button>}
                </>}
                {course.status === "published" && <>
                  <Link className="q-btn small" to={`/instructor/courses/${course.id}/submit`}>Manage revision</Link>
                  <Link className="q-btn small" to={`/instructor/courses/${course.id}/submissions`}>Student submissions</Link>
                  <button className="q-btn small danger" type="button" disabled={busyCourse === course.id} onClick={() => manageCourse(course, "archive")}>{busyCourse === course.id ? "Archiving…" : "Archive"}</button>
                </>}
                {course.status === "archived" && <Link className="q-btn small" to={`/instructor/courses/${course.id}/submit`}>View course</Link>}
              </div>
            </li>;
          })}
        </ul>
        {page.last_page > 1 && <div className="q-page"><span>Page {page.current_page} of {page.last_page}</span><div className="q-actions"><button className="q-btn small" disabled={page.current_page === 1} onClick={() => update("page", page.current_page - 1)}>Previous</button><button className="q-btn small" disabled={page.current_page >= page.last_page} onClick={() => update("page", page.current_page + 1)}>Next</button></div></div>}
      </>}
    </section>
  </div>;
}
