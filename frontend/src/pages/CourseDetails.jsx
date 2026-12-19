import { useEffect, useState } from "react";
import { useSelector } from "react-redux";
import { Link, useParams } from "react-router-dom";
import api from "../api/axios";
import BuyButton from "../components/course/BuyButton";
import "../style/learning.css";
import Reviews from "../components/reviews/Reviews";
import CourseThumbnail from "../components/course/CourseThumbnail";

export default function CourseDetails() {
  const { courseId } = useParams();
  const { user } = useSelector((state) => state.auth);
  const [course, setCourse] = useState(null);
  const [enrolled, setEnrolled] = useState(false);
  const [error, setError] = useState("");

  useEffect(() => {
    setCourse(null);
    setError("");
    setEnrolled(false);

    api
      .get(`/courses/${courseId}`)
      .then((response) => setCourse(response.data))
      .catch(() => setError("Course could not be found."));

    if (user?.role === "student") {
      api
        .get("/my-courses")
        .then((response) => {
          setEnrolled(
            response.data.some(
              (enrollment) => String(enrollment.course_id) === courseId,
            ),
          );
        })
        .catch(() => {});
    }
  }, [courseId, user]);

  if (error) {
    return (
      <p className="state-msg error">
        {error}
      </p>
    );
  }

  if (!course) {
    return (
      <p className="state-msg">
        Loading course...
      </p>
    );
  }

  return (
    <>
      <div className="learning-hero">
        <Link to="/courses">←  All courses</Link>
        <CourseThumbnail src={course.thumbnail} title={course.title} className="course-details-thumbnail" placeholderClassName="course-details-thumbnail-placeholder" />
        <span>
          {course.category?.name} · {course.level}
        </span>
        <h1>{course.title}</h1>
        <p>{course.description}</p>
        <small>By {course.instructor?.name}</small>
      </div>

      <div className="learning-layout">
        <section className="learning-card">
          <h2>Course content</h2>

          {course.sections?.length ? (
            course.sections.map((section) => (
              <div className="learning-section" key={section.id}>
                <h3>{section.title}</h3>

                {section.lessons.map((lesson) => (
                  <div className="learning-row" key={lesson.id}>
                    <span>{lesson.title}</span>
                    <small>
                      {lesson.type}
                      {lesson.duration
                        ? ` · ${lesson.duration} min`
                        : ""}
                    </small>
                  </div>
                ))}
              </div>
            ))
          ) : (
            <p>Course content will be available soon.</p>
          )}
        </section>

        <aside className="learning-card">
          <h2>{Number(course.price) ? `$${course.price}` : "Free"}</h2>
          <p>Learn at your own pace and track your progress.</p>

          {enrolled ? (
            <Link
              className="btn btn-teal"
              to={`/courses/${courseId}/learn`}
            >
              Go to course
            </Link>
          ) : (
            <BuyButton course={course} />
          )}


        
        </aside>
      </div>

        <Reviews type="courses" id={course.id} />
    </>
  );
}
