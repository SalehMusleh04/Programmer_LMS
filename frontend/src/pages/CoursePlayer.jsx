
import { useEffect, useState } from "react";
import { useDispatch, useSelector } from "react-redux";
import { Link, useParams } from "react-router-dom";
import { completeLesson, fetchPlayer } from "../store/progressSlice";
import PersonalizedQuizzes from "../features/Student/PersonalizedQuizzes";
import ResourcesFiles from "../features/Instructor/pages/ResourcesFiles";
import StudentProjects from "../components/course/StudentProjects";
import Reviews from "../components/reviews/Reviews";
import api from "../api/axios";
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
    (state) => state.progress
  );

  const [selected, setSelected] = useState(null);
  const [certificate, setCertificate] = useState(null);
  const [certificateLoading, setCertificateLoading] = useState(false);
  const [certificateError, setCertificateError] = useState(false);
  const [certificateRetry, setCertificateRetry] = useState(0);

  useEffect(() => {
    dispatch(fetchPlayer(courseId));
  }, [courseId, dispatch]);

  useEffect(() => {
    let active = true;

    setCertificate(null);
    setCertificateError(false);

    if (
      !data ||
      String(data.course.id) !== courseId ||
      data.progress_percent !== 100
    ) {
      setCertificateLoading(false);

      return () => {
        active = false;
      };
    }

    setCertificateLoading(true);

    api
      .get("/my-certificates")
      .then(({ data: result }) => {
        if (active) {
          setCertificate(
            result.certificates.find(
              (item) => String(item.course.id) === courseId
            ) || null
          );
        }
      })
      .catch(() => {
        if (active) {
          setCertificateError(true);
        }
      })
      .finally(() => {
        if (active) {
          setCertificateLoading(false);
        }
      });

    return () => {
      active = false;
    };
  }, [
    courseId,
    data?.course.id,
    data?.progress_percent,
    certificateRetry,
  ]);

  const lessons =
    data?.course.sections.flatMap((section) => section.lessons) || [];

  const lesson =
    lessons.find((item) => item.id === selected) || lessons[0];

  if (loading || (data && String(data.course.id) !== courseId)) {
    return <p className="state-msg">Loading course...</p>;
  }

  if (!data) {
    return (
      <p className="state-msg error">
        {error || "Course unavailable."}
      </p>
    );
  }

  const quizSources = new Map([[`course:${data.course.id}`, data.course.title]]);
  for (const section of data.course.sections || []) {
    quizSources.set(`section:${section.id}`, section.title);
    if (section.original_section_id) quizSources.set(`section:${section.original_section_id}`, section.title);
    for (const lesson of section.lessons || []) {
      quizSources.set(`lesson:${lesson.id}`, lesson.title);
      if (lesson.original_lesson_id) quizSources.set(`lesson:${lesson.original_lesson_id}`, lesson.title);
    }
  }

  return (
    <>
      <div className="learning-hero">
        <Link to="/my-courses">← My courses</Link>

        <h1>{data.course.title}</h1>

        <div className="progress-label">
          <span>Lesson progress</span>
          <strong>{data.progress_percent}%</strong>
        </div>

        <progress max="100" value={data.progress_percent} />

        <p>
          Lesson progress tracks completed lessons. To earn your
          certificate, complete every lesson and pass the final exam
          if your course has one.
        </p>

        {certificate ? (
          <a
            className="btn btn-white"
            href={certificate.pdf_url}
            target="_blank"
            rel="noreferrer"
          >
            View certificate
          </a>
        ) : certificateError ? (
          <button
            className="btn btn-white"
            onClick={() =>
              setCertificateRetry((value) => value + 1)
            }
          >
            Retry certificate check
          </button>
        ) : (
          <button className="btn btn-white" disabled>
            {certificateLoading
              ? "Checking certificate..."
              : "Certificate locked"}
          </button>
        )}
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
                    src={`https://www.youtube-nocookie.com/embed/${youtubeId(
                      lesson.video_url
                    )}`}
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
                disabled={
                  saving || data.completed_lessons.includes(lesson.id)
                }
                onClick={() =>
                  dispatch(
                    completeLesson({
                      courseId,
                      lessonId: lesson.id,
                    })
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

            {error && (
              <p className="state-msg error">{error}</p>
            )}
          </section>

          <PersonalizedQuizzes course={data.course} />
        </div>

        <aside className="learning-card">
          <ResourcesFiles student />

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
                    {data.completed_lessons.includes(item.id)
                      ? "✓ "
                      : "○ "}
                    {item.title}
                  </span>
                </button>
              ))}
            </div>
          ))}

          <StudentProjects
            courseId={courseId}
            projects={data.course.coding_projects || []}
            submissions={data.project_submissions || []}
          />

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
                    {quiz.passed ? "Passed ✓ · " : ""}
                    {quiz.is_final ? "Final exam" : `Quiz · ${quizSources.get(`${quiz.quizzable_type}:${quiz.quizzable_id}`) || "Course content"}`}
                  </small>
                </div>
              ))
            ) : (
              <p>No standard quizzes available yet.</p>
            )}

            <small>
              Pass three quizzes to unlock the final exam.
              A certificate also requires all lessons and the final exam
              when available.
            </small>
          </div>
        </aside>
      </div>

      {data.progress_percent === 100 && (
        <Reviews type="courses" id={data.course.id} />
      )}
    </>
  );
}
