import { useDispatch, useSelector } from "react-redux";
import { useNavigate } from "react-router-dom";
import { startCheckout } from "../../store/paymentSlice";
import "../../style/payment.css";

// Put this on the course details page: <BuyButton course={course} />
export default function BuyButton({ course, isEnrolled = false }) {
  const dispatch = useDispatch();
  const navigate = useNavigate();
  const { user } = useSelector((state) => state.auth);
  const { checkoutLoading, checkoutError } = useSelector((state) => state.payment);

  const isFree = Number(course.price) === 0;

  const handleClick = async () => {
    // not logged in -> login first
    if (!user) return navigate("/login");

    const result = await dispatch(startCheckout(course.id));

    if (startCheckout.fulfilled.match(result)) {
      if (result.payload.url) {
        // paid -> leave our site and go to the Stripe checkout page
        window.location.href = result.payload.url;
      } else if (result.payload.enrolled) {
        // free -> enrolled directly
        navigate(`/payment/success?free=1&course=${course.id}`);
      }
    }
  };

  if (isEnrolled) {
    return <button className="btn btn-teal buy-btn" onClick={() => navigate(`/courses/${course.id}`)}>Go to course</button>;
  }

  // only students can buy
  if (user && user.role !== "student") return null;

  return (
    <div className="buy-box">
      <button className="btn btn-peach buy-btn" onClick={handleClick} disabled={checkoutLoading}>
        {checkoutLoading ? "Please wait..." : isFree ? "Enroll for free" : `Buy now · $${course.price}`}
      </button>
      {checkoutError && <p className="buy-error">{checkoutError.message}</p>}
      {!isFree && <small className="buy-note">🔒 Secure payment with Stripe</small>}
    </div>
  );
}