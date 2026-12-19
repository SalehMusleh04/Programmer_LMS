import { useDispatch, useSelector } from "react-redux";
import { Navigate, Outlet } from "react-router-dom";
import { fetchMe } from "../store/authSlice";

export default function ProtectedRoute({ roles }) {
  const dispatch = useDispatch();
  const { user, token, loading, sessionStatus, sessionError } = useSelector((state) => state.auth);

  if (!token) return <Navigate to="/login" replace />;
  if (!user && sessionStatus === "error") return <div className="session-error" role="alert"><p>{sessionError}</p><button type="button" onClick={() => dispatch(fetchMe())}>Try again</button></div>;
  if (loading || !user) return <p>Loading...</p>;

  if (user.role === "instructor" && user.status === "pending") {
    return <Navigate to="/pending" replace />;
  }
  if (roles && !roles.includes(user.role)) {
    return <Navigate to="/" replace />;
  }
  return <Outlet />;
}
