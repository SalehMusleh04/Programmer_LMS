import { useEffect } from "react";
import { useDispatch, useSelector } from "react-redux";
import { Link, useParams } from "react-router-dom";
import { fetchInstructor } from "../store/coursesSlice";
import CourseCard from "../components/course/CourseCard";
import StarRating from "../components/course/StarRating";
import Reviews from "../components/reviews/Reviews";
import "../style/instructor-page.css";

export default function InstructorPage() {
  const { id } = useParams();
  const dispatch = useDispatch();
  const { instructorPage, instructorLoading, instructorError } = useSelector((state) => state.courses);

  useEffect(() => {
    dispatch(fetchInstructor(id));
    window.scrollTo(0, 0);
  }, [dispatch, id]);

  if (instructorLoading || (!instructorPage && !instructorError)) {
    return <p className="state-msg">Loading instructor...</p>;
  }

  if (instructorError) {
    return (
      <div className="empty">
        <span>👤</span>
        <h3>Instructor not found</h3>
        <p>This instructor doesn't exist or is not active.</p>
        <Link to="/courses" className="btn btn-teal btn-sm">Browse courses</Link>
      </div>
    );
  }

  const { instructor, stats, courses } = instructorPage;
  const joined = new Date(instructor.joined_at).toLocaleDateString(undefined, { month: "long", year: "numeric" });

  return (
    <div className="instructor-page">
      {/* ---------- header: same gradient frame as the home hero ---------- */}
      <section className="instructor-hero">
        <div className="instructor-avatar">
          {instructor.avatar ? <img src={instructor.avatar} alt={instructor.name} /> : instructor.name[0]?.toUpperCase()}
        </div>

        <div className="instructor-info">
          <span className="hero-badge">Instructor</span>
          <h1>{instructor.name}</h1>
          <p className="instructor-joined">Teaching on Programmer since {joined}</p>
          {stats.courses_rating > 0 && (
            <div className="instructor-rating">
              <StarRating value={stats.courses_rating} size={18} />
              <strong>{stats.courses_rating}</strong>
              <span>course rating</span>
            </div>
          )}
        </div>

        {/* stats strip (like the home page) */}
        <div className="hero-stats">
          <div><strong>{stats.courses}</strong><span>Courses</span></div>
          <div><strong>{stats.students}</strong><span>Students</span></div>
          <div><strong>{stats.reviews}</strong><span>Reviews</span></div>
        </div>
      </section>

      {/* ---------- about ---------- */}
      <section className="section instructor-about">
        <h2>About me</h2>
        <p>{instructor.bio || "This instructor hasn't written a bio yet."}</p>
      </section>

      {/* ---------- courses ---------- */}
      <section className="section">
        <div className="section-head">
          <h2>Courses by {instructor.name.split(" ")[0]}</h2>
          <span className="results-count">{courses.length} courses</span>
        </div>

        {courses.length === 0 ? (
          <p className="state-msg">No published courses yet.</p>
        ) : (
          <div className="course-grid">
            {courses.map((course) => <CourseCard key={course.id} course={course} />)}
          </div>
        )}
      </section>

      {/* ---------- reviews about the instructor (same component as step 4) ---------- */}
      <Reviews type="instructors" id={instructor.id} />
    </div>
  );
}