import { useEffect, useState } from "react";
import { useSelector } from "react-redux";
import { Link, useParams } from "react-router-dom";
import api from "../api/axios";
import BuyButton from "../components/course/BuyButton";
import "../style/learning.css";
import Reviews from "../components/reviews/Reviews";
import CourseThumbnail from "../components/course/CourseThumbnail";
import ExpandableText from "../components/course/ExpandableText";

export default function CourseDetails() {
  const { courseId } = useParams();
  const { user } = useSelector((state) => state.auth);
  const [course, setCourse] = useState(null);
  const [enrolled, setEnrolled] = useState(false);
  const [error, setError] = useState("");
  const [enrollmentStatus, setEnrollmentStatus] = useState("idle");

  useEffect(() => {
    setCourse(null);
    setError("");
    setEnrolled(false);

    api
      .get(`/courses/${courseId}`)
      .then((response) => setCourse(response.data))
      .catch(() => setError("Course could not be found."));

    if (user?.role === "student") {
      setEnrollmentStatus("loading");
      api
        .get("/my-courses")
        .then((response) => {
          setEnrollmentStatus("ready");
          setEnrolled(
            response.data.some(
              (enrollment) => String(enrollment.course_id) === courseId,
            ),
          );
        })
        .catch(() => setEnrollmentStatus("error"));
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
    <div className="prototype-detail">
      <Link className="prototype-detail-back" to="/courses">Back to Browse</Link>
      <div className="prototype-detail-layout">
        <div className="prototype-detail-main">
          <div className="prototype-detail-intro">
            <div className="prototype-detail-tags"><span>{course.category?.name}</span><span>{course.level}</span></div>
            <h1>{course.title}</h1>
            <ExpandableText text={course.description} as="p" />
          </div>
          {course.instructor && <Link className="prototype-detail-instructor" to={`/instructors/${course.instructor.id}`}><span>Instructor</span><strong>{course.instructor.name}</strong></Link>}
          <section className="prototype-detail-curriculum">
            <h2>Curriculum</h2>
            {course.sections?.length ? course.sections.map((section) => (
              <details key={section.id} className="prototype-detail-section">
                <summary>{section.title}</summary>
                {section.lessons.map((lesson) => <div className="learning-row" key={lesson.id}><span>{lesson.title}</span><small>{lesson.type}{lesson.duration ? ` · ${lesson.duration} min` : ""}</small></div>)}
              </details>
            )) : <p>Course content will be available soon.</p>}
          </section>
          <Reviews type="courses" id={course.id} />
        </div>
        <aside className="prototype-detail-aside">
          <CourseThumbnail src={course.thumbnail} title={course.title} className="prototype-detail-cover" placeholderClassName="prototype-detail-cover prototype-detail-placeholder" />
          <div className="prototype-detail-purchase"><span>Access</span><strong>{Number(course.price) ? `$${course.price}` : "Free"}</strong>
            {enrollmentStatus === "loading" ? <p>Checking enrollment...</p> : enrollmentStatus === "error" ? <p role="alert">Unable to check enrollment. Please refresh the page.</p> : enrolled ? <Link className="btn btn-teal" to={`/courses/${courseId}/learn`}>Go to course</Link> : <BuyButton course={course} />}
          </div>
        </aside>
      </div>
    </div>
  );
}
