import { useSelector } from "react-redux";
import { Navigate, Outlet } from "react-router-dom";

export default function ProtectedRoute({ roles }) {
  const { user, token, loading } = useSelector((state) => state.auth);

  if (!token) return <Navigate to="/login" replace />;
  if (loading || !user) return <p>Loading...</p>;

  if (user.role === "instructor" && user.status === "pending") {
    return <Navigate to="/pending" replace />;
  }
  if (roles && !roles.includes(user.role)) {
    return <Navigate to="/" replace />;
  }
  return <Outlet />;
}