import "../../style/progress-circle.css";

export default function ProgressCircle({ value }) {
  const progress = Math.max(0, Math.min(100, Number(value) || 0));

  return (
    <span className="course-progress" role="img" aria-label={`Course progress: ${progress}%`}>
      <svg viewBox="0 0 40 40" aria-hidden="true">
        <circle className="course-progress-track" cx="20" cy="20" r="17" />
        <circle className="course-progress-fill" cx="20" cy="20" r="17" pathLength="100" strokeDasharray={`${progress} 100`} />
      </svg>
      <span>{progress}%</span>
    </span>
  );
}
