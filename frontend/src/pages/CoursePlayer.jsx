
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
import "../style/course-player-studio.css";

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

  const completed = data.completed_lessons || [];
  const percent = Math.max(0, Math.min(100, Number(data.progress_percent) || 0));

  return (
    <div className="player-page">
      <header className="player-heading">
        <div><Link className="player-back" to="/my-courses">My courses</Link><h1>{data.course.title}</h1></div>
        <div className="player-heading-actions">
          {certificate ? <a className="player-outline" href={certificate.pdf_url} target="_blank" rel="noreferrer">View certificate</a> : certificateError ? <button className="player-outline" onClick={() => setCertificateRetry((value) => value + 1)}>Retry certificate check</button> : <span className="player-certificate">{certificateLoading ? "Checking certificate..." : "Certificate available after completion"}</span>}
        </div>
      </header>
      <div className="player-columns">
        <div className="player-main">
          <section className="player-theater">
            {lesson?.type === "video" && youtubeId(lesson.video_url) ? <div className="player-video"><iframe title={lesson.title} src={`https://www.youtube-nocookie.com/embed/${youtubeId(lesson.video_url)}`} allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowFullScreen /></div> : <div className="player-video player-video-placeholder"><div><span>ATHAR LEARNING</span><h2>{lesson?.title || "No lessons yet"}</h2><p>{lesson?.type === "video" ? "This video is unavailable or cannot be embedded." : lesson ? "Continue with the lesson below." : "Lessons will appear here when they are available."}</p></div></div>}
            <div className="player-lesson-detail"><div className="player-lesson-heading"><div><span>Current lesson</span><h2>{lesson?.title || "No lessons yet"}</h2></div>{lesson && <button className="player-complete" disabled={saving || completed.includes(lesson.id)} onClick={() => dispatch(completeLesson({ courseId, lessonId: lesson.id }))}>{completed.includes(lesson.id) ? "Completed" : saving ? "Saving..." : "Mark as complete"}</button>}</div>{lesson?.content && <p className="player-lesson-text">{lesson.content}</p>}{error && <p className="state-msg error">{error}</p>}</div>
          </section>
          <PersonalizedQuizzes course={data.course} />
        </div>
        <aside className="player-sidebar" aria-label="Course curriculum">
          <div className="player-progress"><div><h2>Course progress</h2><p>{completed.length} of {lessons.length} lessons completed</p></div><strong>{percent}%</strong><progress max="100" value={percent} aria-label="Course progress" /></div>
          <div className="player-curriculum"><h2>Course content</h2>{data.course.sections.map((section) => <details className="player-section" key={section.id} open><summary><span>{section.title}</span><small>{section.lessons.length} lessons</small></summary><div>{section.lessons.map((item) => <button type="button" className={`player-lesson ${lesson?.id === item.id ? "is-active" : ""}`} key={item.id} onClick={() => setSelected(item.id)} aria-current={lesson?.id === item.id ? "true" : undefined}><span className={`player-lesson-status ${completed.includes(item.id) ? "is-complete" : ""}`} aria-hidden="true" /><span>{item.title}<small>{item.type}{item.duration ? ` / ${item.duration} min` : ""}</small></span></button>)}</div></details>)}</div>
        </aside>
      </div>
      <div className="player-extras"><section className="player-extra-card"><h2>Resources</h2><ResourcesFiles student /></section><section className="player-extra-card"><h2>Projects and assessments</h2><StudentProjects courseId={courseId} projects={data.course.coding_projects || []} submissions={data.project_submissions || []} /><div className="player-assessments"><h3>Quizzes & exams</h3>{data.quizzes.length ? data.quizzes.map((quiz) => <div className="player-assessment" key={quiz.id}>{quiz.locked ? <span>{quiz.title} (Locked)</span> : <Link to={`/courses/${courseId}/quizzes/${quiz.id}`}>{quiz.title}</Link>}<small>{quiz.passed ? "Passed" : quiz.is_final ? "Final exam" : "Quiz"}</small></div>) : <p>No standard quizzes available yet.</p>}<p>Pass three quizzes to unlock the final exam. Complete all lessons and the final exam when available to earn your certificate.</p></div></section></div>
      <Reviews type="courses" id={data.course.id} />
    </div>
  );
}
