import { useEffect, useState } from "react";
import { useDispatch, useSelector } from "react-redux";
import { Link, useSearchParams } from "react-router-dom";
import { fetchPaymentStatus, resetPaymentStatus } from "../store/paymentSlice";
import "../style/payment.css";

const MAX_TRIES = 6; // 6 tries x 2 seconds = 12 seconds

export default function PaymentSuccess() {
  const dispatch = useDispatch();
  const [params] = useSearchParams();
  const sessionId = params.get("session_id");
  const isFree = params.get("free") === "1";
  const freeCourseId = params.get("course");

  const { current, statusError } = useSelector((state) => state.payment);
  const [tries, setTries] = useState(0);

  // forget any payment from a previous visit
  useEffect(() => {
    dispatch(resetPaymentStatus());
  }, [dispatch, sessionId]);

  // Stripe sends the user here BEFORE (or at the same time as) the webhook.
  // So we ask the backend every 2 seconds until the status becomes "paid".
  useEffect(() => {
    if (isFree || !sessionId) return;
    if (current?.status === "paid" || current?.status === "failed" || tries >= MAX_TRIES) return;

    const timer = setTimeout(() => {
      dispatch(fetchPaymentStatus(sessionId));
      setTries((t) => t + 1);
    }, tries === 0 ? 0 : 2000);

    return () => clearTimeout(timer);
  }, [dispatch, sessionId, isFree, current?.status, tries]);

  // ---------- free course ----------
  if (isFree) {
    return (
      <div className="pay-page">
        <div className="pay-card">
          <div className="pay-icon success">✓</div>
          <h1>You're enrolled!</h1>
          <p>This course is free. You can start learning right now.</p>
          <div className="pay-actions">
            <Link to={`/courses/${freeCourseId}/learn`} className="btn btn-teal">Start learning</Link>
            <Link to="/courses" className="btn btn-outline">Browse more</Link>
          </div>
        </div>
      </div>
    );
  }

  if (!sessionId) {
    return (
      <div className="pay-page">
        <div className="pay-card">
          <h1>Payment details unavailable</h1>
          <p>We couldn't find a payment session. Check your courses or return to the course page.</p>
          <div className="pay-actions">
            <Link to="/my-courses" className="btn btn-teal">My courses</Link>
            <Link to="/courses" className="btn btn-outline">Browse courses</Link>
          </div>
        </div>
      </div>
    );
  }

  // ---------- paid course ----------
  const isPaid = current?.status === "paid";
  const isFailed = current?.status === "failed";
  const stillWaiting = !isPaid && !isFailed && tries < MAX_TRIES && !statusError;

  return (
    <div className="pay-page">
      <div className="pay-card">
        {stillWaiting && (
          <>
            <div className="pay-icon loading"><span className="spinner" /></div>
            <h1>Confirming your payment...</h1>
            <p>This takes a few seconds. Please don't close the page.</p>
          </>
        )}

        {isPaid && (
          <>
            <div className="pay-icon success">✓</div>
            <h1>Payment successful!</h1>
            <p>You are now enrolled in <strong>{current.course?.title}</strong>.</p>

            <div className="receipt">
              <div><span>Course</span><strong>{current.course?.title}</strong></div>
              <div><span>Amount</span><strong>${current.amount} {current.currency?.toUpperCase()}</strong></div>
              <div><span>Date</span><strong>{new Date(current.created_at).toLocaleDateString()}</strong></div>
              <div><span>Status</span><strong className="paid-tag">Paid</strong></div>
            </div>

            <div className="pay-actions">
              <Link to={`/courses/${current.course?.id}/learn`} className="btn btn-teal">Start learning</Link>
              <Link to="/courses" className="btn btn-outline">Browse more</Link>
            </div>
          </>
        )}

        {isFailed && (
          <>
            <div className="pay-icon failed">✕</div>
            <h1>Payment failed</h1>
            <p>Your payment didn't go through. You were not charged.</p>
            <div className="pay-actions">
              <Link to={current.course?.id ? `/courses/${current.course.id}` : "/courses"} className="btn btn-peach">Try again</Link>
            </div>
          </>
        )}

        {!stillWaiting && !isPaid && !isFailed && (
          <>
            <div className="pay-icon pending">⏳</div>
            <h1>Still processing</h1>
            <p>
              {statusError?.message ?? "We haven't received the confirmation from Stripe yet."} Refresh this
              page in a minute. If you were charged, you'll be enrolled automatically.
            </p>
            <div className="pay-actions">
              <button className="btn btn-teal" onClick={() => setTries(0)}>Check again</button>
              <Link to="/courses" className="btn btn-outline">Browse courses</Link>
            </div>
          </>
        )}
      </div>
    </div>
  );
}
