import { useDispatch } from "react-redux";
import { useNavigate } from "react-router-dom";
import { logout } from "../../store/authSlice";
import "../../style/auth.css";
export default function Pending() {
  const dispatch = useDispatch();
  const navigate = useNavigate();

  const handleLogout = async () => {
    await dispatch(logout());
    navigate("/login");
  };

  return (
    <div>
      <h2>Your application is under review</h2>
      <p>We will notify you once the admin approves your account.</p>
      <button onClick={handleLogout}>Logout</button>
    </div>
  );
}