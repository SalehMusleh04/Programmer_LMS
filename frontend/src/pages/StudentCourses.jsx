import { useEffect, useState } from "react";
import { useDispatch, useSelector } from "react-redux";
import { Link } from "react-router-dom";
import { fetchEnrollments } from "../store/enrollmentSlice";
import "../style/learning.css";
import "../style/prototype-learning.css";

const progressOf = (enrollment) => Math.max(0, Math.min(100, Number(enrollment.progress_percent) || 0));
const courseUrl = (enrollment) => `/courses/${enrollment.course_id}/learn`;

export default function StudentCourses() {
  const dispatch = useDispatch();
  const { items, loading, error } = useSelector((state) => state.enrollment);
  const [tab, setTab] = useState("all");

  useEffect(() => { dispatch(fetchEnrollments()); }, [dispatch]);

  const enrolled = items.filter((item) => item.course);
  const resume = enrolled.find((item) => progressOf(item) < 100) || enrolled[0];
  const filtered = enrolled.filter((item) => tab === "all" || (tab === "completed" ? progressOf(item) >= 100 : progressOf(item) < 100));

  return (
    <section className="my-learning">
      <header className="my-learning-header">
        <div><h1>My Learning</h1><p className="my-learning-subtitle">Your courses, all in one place.</p></div>
        <div className="my-learning-tabs" role="group" aria-label="Filter courses by progress">
          {[["all", "All"], ["in-progress", "In Progress"], ["completed", "Completed"]].map(([value, label]) => (
            <button type="button" key={value} aria-pressed={tab === value} onClick={() => setTab(value)}>{label}</button>
          ))}
        </div>
      </header>
      {loading ? <p className="state-msg">Loading your courses...</p> : error ? <p className="state-msg error">Could not load your courses.</p> : !enrolled.length ? (
        <div className="my-learning-empty"><p>You have not enrolled in any courses yet.</p><Link className="my-learning-primary" to="/courses">Explore courses</Link></div>
      ) : <>
        <div className="my-learning-resume">
          <div><span className="my-learning-kicker">{progressOf(resume) >= 100 ? "Completed course" : "Continue learning"}</span><h2>{resume.course.title}</h2><div className="my-learning-resume-progress"><progress max="100" value={progressOf(resume)} aria-label={`${progressOf(resume)}% complete`} /><span>{progressOf(resume)}% complete</span></div></div>
          <Link className="my-learning-primary" to={courseUrl(resume)}>{progressOf(resume) >= 100 ? "Review course" : "Continue course"}</Link>
        </div>
        <div className="my-learning-grid">
          {filtered.length ? filtered.map((enrollment) => {
            const progress = progressOf(enrollment);
            return <article className="my-learning-course" key={enrollment.id}>
              <div><span className="my-learning-status">{progress >= 100 ? "Completed" : "In Progress"}</span><h3>{enrollment.course.title}</h3></div>
              <progress max="100" value={progress} aria-label={`${progress}% complete`} />
              <Link className="my-learning-course-link" to={courseUrl(enrollment)}>{progress >= 100 ? "Review Course" : "Resume Learning"}</Link>
            </article>;
          }) : <div className="my-learning-empty">No courses in this tab yet.</div>}
        </div>
      </>}
    </section>
  );
}
