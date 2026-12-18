import { BookOpen, Star, UserRound } from "lucide-react";
import { fetchInstructorReviews } from "../api/reviewsApi";
import { dateLabel, useInstructorList } from "../useInstructorList";
import { Filters, ListResults, Person } from "../components/InstructorList";
import "../styles/Reviews.css";

const sorts = { "": "Newest first", oldest: "Oldest first", highest: "Highest rating", lowest: "Lowest rating" };
const ratings = [5, 4, 3, 2, 1];

function Stars({ value }) {
  return <span className="stars" role="img" aria-label={value + " out of 5"}>
    {[1, 2, 3, 4, 5].map(n => <Star key={n} size={17} aria-hidden="true"
      className={n <= Math.round(value) ? "on" : ""} fill="currentColor" />)}
  </span>;
}

function Summary({ summary }) {
  const total = summary?.total;
  return <section className="reviews-summary" aria-label="Matching reviews">
    <div>
      <div className="reviews-score">{total ? Number(summary.average_rating).toFixed(1) : "—"} <span>/ 5</span></div>
      <Stars value={summary?.average_rating || 0} />
      <small>{total ?? "—"} {total === 1 ? "review" : "reviews"}</small>
    </div>
    <div className="il-distribution">
      {ratings.map(n => <div key={n}>
        <span>{n} ★</span>
        <progress max={total || 1} value={summary?.distribution[n] || 0} aria-label={n + " stars"} />
        <span>{summary?.distribution[n] ?? 0}</span>
      </div>)}
    </div>
  </section>;
}

export default function Reviews() {
  const list = useInstructorList(fetchInstructorReviews);
  const { data, filters, update } = list;
  return <section className="instructor-page reviews-page il-page">
    <header className="page-header">
      <h1>Reviews</h1>
      <p>See what students say about your courses and teaching.</p>
    </header>
    <Summary summary={data?.summary} />
    <div className="reviews-tabs" role="group" aria-label="Review target">
      {Object.entries({ "": "All reviews", course: "My courses", instructor: "About me" }).map(([value, label]) =>
        <button key={value} aria-pressed={(filters.type || "") === value}
          onClick={() => update({ type: value, courseId: "" })}>{label}</button>)}
    </div>
    <Filters list={list} placeholder="Student or comment" sorts={sorts}>
      <label>Rating
        <select value={filters.rating || ""} onChange={e => update({ rating: e.target.value })}>
          <option value="">All ratings</option>
          {ratings.map(n => <option key={n} value={n}>{n} {n === 1 ? "star" : "stars"}</option>)}
        </select>
      </label>
    </Filters>
    <ListResults list={list} meta={data?.reviews} noun="reviews">
      <div className="reviews-list">
        {data?.reviews.data.map(r => <article key={r.id} className="review-card">
          <header className="review-head">
            <Person person={r.student}>{dateLabel(r.created_at)}</Person>
            <Stars value={r.rating} />
          </header>
          {r.comment && <p dir="auto" className="review-comment">{r.comment}</p>}
          <footer>
            <span className={"review-target " + r.target.type}>
              {r.target.type === "course" ? <BookOpen size={15} /> : <UserRound size={15} />}
              {r.target.type === "course" ? r.target.title : "About you"}
            </span>
          </footer>
        </article>)}
      </div>
    </ListResults>
  </section>;
}
