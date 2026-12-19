import { useEffect } from "react";
import { useDispatch, useSelector } from "react-redux";
import { Link } from "react-router-dom";
import CourseThumbnail from "../components/course/CourseThumbnail";
import { fetchEnrollments } from "../store/enrollmentSlice";
import ExpandableText from "../components/course/ExpandableText";
import "../style/learning.css";

export default function StudentCourses() {
  const dispatch = useDispatch();
  const { items, loading, error } = useSelector((state) => state.enrollment);

  useEffect(() => {
    dispatch(fetchEnrollments());
  }, [dispatch]);

  return (
    <>
      <div className="learning-hero">
        <h1>My Courses</h1>
        <p>Pick up where you left off and keep learning.</p>
      </div>

      {loading ? (
        <p className="state-msg">
          Loading your courses...
        </p>
      ) : error ? (
        <p className="state-msg error">
          Could not load your courses.
        </p>
      ) : !items.length ? (
        <div className="learning-card learning-empty">
          <h2>Start your learning journey</h2>
          <p>You have not enrolled in any courses yet.</p>
          <Link
            className="btn btn-teal"
            to="/courses"
          >
            Explore courses
          </Link>
        </div>
      ) : (
        <div className="course-grid learning-grid">
          {items
            .filter((enrollment) => enrollment.course)
            .map((enrollment) => (
              <article
                className="learning-card"
                key={enrollment.id}
              >
                <CourseThumbnail src={enrollment.course.thumbnail} title={enrollment.course.title} className="learning-thumbnail" placeholderClassName="learning-thumbnail" />

                <small>{enrollment.course.category?.name}</small>

                <ExpandableText text={enrollment.course.title} as="h2" />

                <p>By {enrollment.course.instructor?.name}</p>

                <div className="progress-label">
                  <span>Your progress</span>
                  <strong>{enrollment.progress_percent}%</strong>
                </div>

                <progress
                  max="100"
                  value={enrollment.progress_percent}
                />

                <Link
                  className="btn btn-teal"
                  to={`/courses/${enrollment.course_id}/learn`}
                >
                  Continue learning
                </Link>
              </article>
            ))}
        </div>
      )}
    </>
  );
}
