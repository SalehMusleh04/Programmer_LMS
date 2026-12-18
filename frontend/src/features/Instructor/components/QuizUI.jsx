import { Link } from "react-router-dom";
import { quizPath } from "../quizConfig";
import Icon from "./InstructorIcon";

export function QuizBack({ id }) {
  return (
    <Link className="q-back" to={id ? quizPath + "/" + id : quizPath}>
      <Icon name="back" size={16} /> {id ? "Quiz details" : "All quizzes"}
    </Link>
  );
}

export function LoadState({ request }) {
  if (request.error) {
    return <div role="alert" className="q-alert">{request.error}
      <button type="button" onClick={request.retry}>Try again</button>
    </div>;
  }
  if (!request.loading) return null;
  return <div className="q-skeleton" role="status" aria-label="Loading"><span /><span /><span /></div>;
}

export function QuizStatus({ published }) {
  return <span className="q-status" data-published={published}>{published ? "Published" : "Draft"}</span>;
}

export function Summary({ rows }) {
  return <dl className="q-summary">
    {rows.map(([key, value]) => <div key={key}><dt>{key}</dt><dd>{value}</dd></div>)}
  </dl>;
}

export function SectionTitle({ icon, children }) {
  return <h2 className="q-section-title"><Icon name={icon} size={20} />{children}</h2>;
}

export function EmptyQuizArt() {
  return (
    <svg className="q-art" viewBox="0 0 236 164" fill="none" aria-hidden="true">
      <ellipse cx="117" cy="147" rx="88" ry="6" fill="#e2edf0" />
      <circle cx="117" cy="83" r="72" fill="#e3f1f3" />
      <g stroke="#215364" strokeWidth="2.3" strokeLinejoin="round" strokeLinecap="round">
        <g transform="rotate(-12 104 89)">
          <rect x="63" y="28" width="93" height="113" rx="10" fill="#93c9cd" />
          <rect x="69" y="34" width="81" height="101" rx="6" fill="white" />
          <rect x="91" y="21" width="38" height="18" rx="5" fill="#ffcea9" />
          <path d="M90 57h42m-42 9h25" stroke="#a7c1ca" strokeWidth="4"/>
          <path d="M86 86l5 5 9-12m-14 31 5 5 9-12" stroke="#2f7f8f" strokeWidth="4" />
          <path d="M110 86h21m-21 24h17" stroke="#a7c1ca" strokeWidth="4" />
        </g>
        <g transform="rotate(8 159 108)">
          <rect x="128" y="81" width="65" height="52" rx="9" fill="#16324f" />
          <path d="M150 99l-8 8 8 8m21-16 8 8-8 8" stroke="white" strokeWidth="3.6" />
          <path d="M164 96l-7 22" stroke="#ffcea9" strokeWidth="3.6" />
        </g>
        <path d="M180 20q1 15 15 16-14 2-15 16-2-14-15-16 13-1 15-16Z" fill="#ffc678" />
        <path d="M35 78v14m-7-7h14M202 60v10m-5-5h10" stroke="#2f7f8f"/>
        <circle cx="47" cy="44" r="3" fill="#ffcea9" />
      </g>
    </svg>
  );
}
