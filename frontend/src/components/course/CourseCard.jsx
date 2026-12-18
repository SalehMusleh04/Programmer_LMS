import { Link } from "react-router-dom";
import StarRating from "./StarRating";
import "../../style/course-card.css";
import BuyButton from "../course/BuyButton";

export default function CourseCard({ course }) {
  return (
    <article className="course-card">
      <Link to={`/courses/${course.id}`} className="course-thumb">
        {course.thumbnail ? (
          <img src={course.thumbnail} alt={course.title} loading="lazy" />
        ) : (
          <div className="course-thumb-placeholder">{course.title?.[0]}</div>
        )}
        <span className="course-level">{course.level}</span>
      </Link>

      <div className="course-body">
        {course.category && <span className="course-category">{course.category.name}</span>}

        <Link to={`/courses/${course.id}`} className="course-title">{course.title}</Link>

        {course.instructor && (
          <Link to={`/instructors/${course.instructor.id}`} className="course-instructor">
            by {course.instructor.name}
          </Link>
        )}

        <div className="course-rating">
          <strong>{course.rating || "New"}</strong>
          <StarRating value={course.rating} />
          <span>({course.reviews_count})</span>
        </div>

        <div className="course-footer">
          <span className="course-students">👥 {course.students_count} students</span>
          <span className={`course-price ${course.is_free ? "free" : ""}`}>
            {course.is_free ? "Free" : `$${course.price}`}
          </span>
        </div>


        

      </div>
    </article>
  );
}