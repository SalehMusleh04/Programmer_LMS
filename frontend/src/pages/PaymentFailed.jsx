import { Link, useSearchParams } from "react-router-dom";
import "../style/payment.css";

// Stripe sends the user here when they press "back" / cancel on the checkout page
export default function PaymentFailed() {
  const [params] = useSearchParams();
  const courseId = params.get("course");

  return (
    <div className="pay-page">
      <div className="pay-card">
        <div className="pay-icon failed">✕</div>
        <h1>Payment cancelled</h1>
        <p>No worries, you were not charged. You can try again whenever you're ready.</p>

        <ul className="pay-tips">
          <li>Check your card number, expiry date and CVC.</li>
          <li>Make sure your card has enough balance.</li>
          <li>Try another card if the problem continues.</li>
        </ul>

        <div className="pay-actions">
          {courseId && <Link to={`/courses/${courseId}`} className="btn btn-peach">Try again</Link>}
          <Link to="/courses" className="btn btn-outline">Browse courses</Link>
        </div>
      </div>
    </div>
  );
}