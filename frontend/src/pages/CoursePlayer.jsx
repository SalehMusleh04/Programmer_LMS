import { useEffect, useState } from "react";
import { useDispatch, useSelector } from "react-redux";
import { Link, useParams } from "react-router-dom";
import { completeLesson, fetchPlayer } from "../store/progressSlice";
import PersonalizedQuizzes from "../features/Student/PersonalizedQuizzes";
import "../style/learning.css";

function youtubeId(value) {
  try {
    const url = new URL(value);
    const host = url.hostname.replace(/^www\./, "");
    const id =
      host === "youtu.be"
        ? url.pathname.slice(1)
        : url.searchParams.get("v") ||
          url.pathname.match(/\/(?:embed|shorts)\/([^/?]+)/)?.[1];
    return id && /^[A-Za-z0-9_-]{11}$/.test(id) ? id : "";
  } catch {
    return "";
  }
}

export default function CoursePlayer() {
  const { courseId } = useParams();
  return <CourseContent key={courseId} courseId={courseId} />;
}

function CourseContent({ courseId }) {
  const dispatch = useDispatch();
  const { data, loading, saving, error } = useSelector(
    (state) => state.progress,
  );
  const [selected, setSelected] = useState(null);

  useEffect(() => {
    dispatch(fetchPlayer(courseId));
  }, [courseId, dispatch]);

  const lessons =
    data?.course.sections.flatMap((section) => section.lessons) || [];
  const lesson = lessons.find((item) => item.id === selected) || lessons[0];

  if (loading || (data && String(data.course.id) !== courseId)) {
    return <p className="state-msg">Loading course...</p>;
  }

  if (!data) {
    return <p className="state-msg error">{error || "Course unavailable."}</p>;
  }

  return (
    <>
      <div className="learning-hero">
        <Link to="/my-courses">← My courses</Link>
        <h1>{data.course.title}</h1>

        <div className="progress-label">
          <span>Course progress</span>
          <strong>{data.progress_percent}%</strong>
        </div>

        <progress max="100" value={data.progress_percent} />
      </div>

      <div className="learning-layout player-layout">
        <div className="student-lesson-column">
          <section className="learning-card">
            <h2>{lesson?.title || "No lessons yet"}</h2>

            {lesson?.type === "video" &&
              (youtubeId(lesson.video_url) ? (
                <div className="learning-video youtube-player">
                  <iframe
                    title={lesson.title}
                    src={`https://www.youtube-nocookie.com/embed/${youtubeId(lesson.video_url)}`}
                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                    allowFullScreen
                  />
                </div>
              ) : (
                <p className="state-msg error">
                  This YouTube video URL is unavailable or cannot be embedded.
                </p>
              ))}

            {lesson?.content && (
              <p className="lesson-content">{lesson.content}</p>
            )}

            {lesson && (
              <button
                className="btn btn-teal"
                disabled={saving || data.completed_lessons.includes(lesson.id)}
                onClick={() =>
                  dispatch(
                    completeLesson({
                      courseId,
                      lessonId: lesson.id,
                    }),
                  )
                }
              >
                {data.completed_lessons.includes(lesson.id)
                  ? "Lesson completed ✓"
                  : saving
                    ? "Saving..."
                    : "Mark lesson as completed"}
              </button>
            )}

            {error && <p className="state-msg error">{error}</p>}
          </section>
          <PersonalizedQuizzes course={data.course} />
        </div>

        <aside className="learning-card">
          <h2>Course content</h2>

          {data.course.sections.map((section) => (
            <div className="learning-section" key={section.id}>
              <h3>{section.title}</h3>

              {section.lessons.map((item) => (
                <button
                  className={`lesson-button ${
                    lesson?.id === item.id ? "active" : ""
                  }`}
                  key={item.id}
                  onClick={() => setSelected(item.id)}
                >
                  <span>
                    {data.completed_lessons.includes(item.id) ? "✓ " : "○ "}
                    {item.title}
                  </span>
                </button>
              ))}
            </div>
          ))}

          <div className="learning-section">
            <h3>Quizzes & exams</h3>

            {data.quizzes.length ? (
              data.quizzes.map((quiz) => (
                <div className="learning-row" key={quiz.id}>
                  {quiz.locked ? (
                    <span>{quiz.title} (Locked)</span>
                  ) : (
                    <Link
                      className="link-more"
                      to={`/courses/${courseId}/quizzes/${quiz.id}`}
                    >
                      {quiz.title}
                    </Link>
                  )}

                  <small>
                    {quiz.passed
                      ? "Passed ✓"
                      : quiz.is_final
                        ? "Final exam"
                        : "Quiz"}
                  </small>
                </div>
              ))
            ) : (
              <p>No standard quizzes available yet.</p>
            )}

            <small>Pass three quizzes to unlock the final exam.</small>
          </div>
        </aside>
      </div>
    </>
  );
}
