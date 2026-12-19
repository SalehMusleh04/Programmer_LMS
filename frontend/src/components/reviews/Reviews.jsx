import { useEffect } from "react";
import { useDispatch, useSelector } from "react-redux";
import { fetchReviews } from "../../store/reviewsSlice";
import StarRating from "../course/StarRating";
import ReviewForm from "./ReviewForm";
import "../../style/reviews.css";

// Use it on any page:
//   <Reviews type="courses" id={course.id} />        (course details page)
//   <Reviews type="instructors" id={instructor.id} /> (public instructor page, step 5)
export default function Reviews({ type, id }) {
  const dispatch = useDispatch();
  const { user } = useSelector((state) => state.auth);
  const { summary, list, meta, canReview, loading, error } = useSelector((state) => state.reviews);

  useEffect(() => {
    dispatch(fetchReviews({ type, id }));
  }, [dispatch, type, id, user?.id]); // user?.id: reload after login/logout to update "can_review"

  const loadMore = () => dispatch(fetchReviews({ type, id, page: meta.current_page + 1 }));

  return (
    <section className="reviews">
      <h2>Ratings & reviews</h2>

      {/* ---------- summary ---------- */}
      <div className="reviews-summary">
        <div className="reviews-average">
          <strong>{summary.count ? summary.average : "–"}</strong>
          <StarRating value={summary.average} size={18} />
          <span>{summary.count} {summary.count === 1 ? "review" : "reviews"}</span>
        </div>

        <div className="reviews-bars">
          {[5, 4, 3, 2, 1].map((star) => {
            const count = summary.distribution[star] ?? 0;
            const percent = summary.count ? Math.round((count / summary.count) * 100) : 0;
            return (
              <div key={star} className="bar-row">
                <span>{star} ★</span>
                <div className="bar"><div style={{ width: `${percent}%` }} /></div>
                <small>{count}</small>
              </div>
            );
          })}
        </div>
      </div>

      {/* ---------- form (eligible students only) ---------- */}
      {canReview && <ReviewForm type={type} id={id} />}
      {user?.role === "student" && !canReview && (
        <p className="reviews-hint">{type === "courses" ? "Complete this course to leave a review." : "Complete a course by this instructor to leave a review."}</p>
      )}

      {/* ---------- list ---------- */}
      {error && <p className="state-msg error">{error.message}</p>}
      {!loading && !error && list.length === 0 && <p className="state-msg">No reviews yet. Be the first!</p>}

      <ul className="review-list">
        {list.map((review) => (
          <li key={review.id} className="review-item">
            <span className="avatar">
              {review.user?.avatar ? <img src={review.user.avatar} alt="" /> : review.user?.name?.[0]?.toUpperCase()}
            </span>
            <div>
              <div className="review-head">
                <strong>{review.user?.name}</strong>
                <small>{new Date(review.created_at).toLocaleDateString()}</small>
              </div>
              <StarRating value={review.rating} />
              {review.comment && <p>{review.comment}</p>}
            </div>
          </li>
        ))}
      </ul>

      {meta.current_page < meta.last_page && (
        <div className="center-btn">
          <button className="btn btn-outline btn-sm" onClick={loadMore} disabled={loading}>
            {loading ? "Loading..." : "Load more reviews"}
          </button>
        </div>
      )}
    </section>
  );
}