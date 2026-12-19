import { useState } from "react";
import { Link, NavLink, useNavigate } from "react-router-dom";
import { useDispatch, useSelector } from "react-redux";
import { logout } from "../../store/authSlice";

export default function Navbar() {
  const { user } = useSelector((state) => state.auth);
  const dispatch = useDispatch();
  const navigate = useNavigate();
  const [menuOpen, setMenuOpen] = useState(false);

  const handleLogout = async () => {
    await dispatch(logout());
    navigate("/");
  };

  return (
    <header className="navbar">
      <Link to="/" className="navbar-logo">
        <span className="logo-mark">{"</>"}</span>
        Programmer
      </Link>

      <button className="navbar-burger" onClick={() => setMenuOpen(!menuOpen)} aria-label="Menu">
        <span /><span /><span />
      </button>

      <nav className={`navbar-links ${menuOpen ? "open" : ""}`} onClick={() => setMenuOpen(false)}>
        <NavLink to="/" end>Home</NavLink>
        <NavLink to="/courses">Courses</NavLink>
        {user?.role === "instructor" && user.status === "active" && (
          <NavLink to="/instructor/quizzes">AI Quizzes</NavLink>
        )}
        {user?.role === "student" && <NavLink to="/my-courses">My Courses</NavLink>}
        {user?.role === "student" && <NavLink to="/my-certificates">Certificates</NavLink>}

        <div className="navbar-actions">
          {user ? (
            <>
              <Link to="/profile" className="navbar-user">
                <span className="avatar">
  {user.avatar_url ? <img src={user.avatar_url} alt="" /> : user.name?.[0]?.toUpperCase()}
</span>
                {user.name}
              </Link>
              <button className="btn btn-outline btn-sm" onClick={handleLogout}>Logout</button>
            </>
          ) : (
            <>
              <Link to="/login" className="navbar-signin">Sign in</Link>
              <Link to="/register" className="btn btn-peach btn-sm">Join for free</Link>
            </>
          )}
        </div>
      </nav>
    </header>
  );
}
