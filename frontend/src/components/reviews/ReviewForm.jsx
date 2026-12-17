import { useEffect, useState } from "react";
import { useDispatch, useSelector } from "react-redux";
import { saveReview, deleteReview, clearSaveError } from "../../store/reviewsSlice";
import StarInput from "./StarInput";

export default function ReviewForm({ type, id }) {
  const dispatch = useDispatch();
  const { myReview, saving, saveError } = useSelector((state) => state.reviews);

  const [rating, setRating] = useState(0);
  const [comment, setComment] = useState("");
  const [editing, setEditing] = useState(false);

  // when my old review arrives, fill the form with it
  useEffect(() => {
    setRating(myReview?.rating ?? 0);
    setComment(myReview?.comment ?? "");
    setEditing(!myReview);
  }, [myReview]);

  useEffect(() => {
    dispatch(clearSaveError());
  }, [dispatch, id]);

  const handleSubmit = async (e) => {
    e.preventDefault();
    if (!rating) return;
    const result = await dispatch(saveReview({ type, id, rating, comment: comment.trim() }));
    if (saveReview.fulfilled.match(result)) setEditing(false);
  };

  const handleDelete = () => {
    if (myReview) dispatch(deleteReview({ type, id, reviewId: myReview.id }));
  };

  // already reviewed and not editing -> show it with Edit / Delete
  if (myReview && !editing) {
    return (
      <div className="review-form done">
        <div>
          <h4>Your review</h4>
          <span className="stars"><span className="on">{"★".repeat(myReview.rating)}</span>{"★".repeat(5 - myReview.rating)}</span>
          {myReview.comment && <p>{myReview.comment}</p>}
        </div>
        <div className="review-form-actions">
          <button className="btn btn-outline btn-sm" onClick={() => setEditing(true)}>Edit</button>
          <button className="btn btn-sm danger" onClick={handleDelete}>Delete</button>
        </div>
      </div>
    );
  }

  return (
    <form className="review-form" onSubmit={handleSubmit}>
      <h4>{myReview ? "Edit your review" : "Rate this " + (type === "courses" ? "course" : "instructor")}</h4>
      <StarInput value={rating} onChange={setRating} />
      <textarea
        value={comment}
        onChange={(e) => setComment(e.target.value)}
        placeholder="Tell other students what you think (optional)"
        maxLength={1000}
        rows={3}
      />
      {saveError && <p className="buy-error">{saveError.message}</p>}
      <div className="review-form-actions">
        {myReview && <button type="button" className="btn btn-outline btn-sm" onClick={() => setEditing(false)}>Cancel</button>}
        <button className="btn btn-teal btn-sm" disabled={!rating || saving}>
          {saving ? "Saving..." : myReview ? "Update review" : "Submit review"}
        </button>
      </div>
    </form>
  );
}