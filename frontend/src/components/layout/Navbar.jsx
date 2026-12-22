import { useState } from "react";
import { Link, NavLink, useLocation, useNavigate } from "react-router-dom";
import { useDispatch, useSelector } from "react-redux";
import { logout } from "../../store/authSlice";
import atharLogo from "../../features/admin/assets/branding/athar-logo-merged-dark.svg";
import atharLogoLight from "../../features/admin/assets/branding/athar-logo-merged-white.svg";
import ThemeToggle from "../../features/admin/components/ThemeToggle";
import useAdminTheme from "../../features/admin/hooks/useAdminTheme";

export default function Navbar() {
  const { user } = useSelector((state) => state.auth);
  const dispatch = useDispatch();
  const navigate = useNavigate();
  const location = useLocation();
  const isHome = location.pathname === "/";
  const [menuOpen, setMenuOpen] = useState(false);
  const { theme } = useAdminTheme();

  const handleLogout = async () => {
    await dispatch(logout());
    navigate("/");
  };

  return (
    <header className="navbar">
      <Link to="/" className="navbar-logo">
        <img src={theme === "dark" ? atharLogoLight : atharLogo} alt="Athar" className="site-brand-logo" />
      </Link>

      <nav className={`navbar-links ${menuOpen ? "open" : ""}`} onClick={() => setMenuOpen(false)}>
        <NavLink to="/" end>Home</NavLink>
        <NavLink to="/courses">Courses</NavLink>
        {user?.role === "student" && <NavLink to="/my-courses">My Courses</NavLink>}
        <NavLink to="/about">About us</NavLink>
        {user?.role === "instructor" && user.status === "active" && (
          <NavLink to="/instructor/quizzes">AI Quizzes</NavLink>
        )}
        {user?.role === "student" && <NavLink to="/my-certificates">Certificates</NavLink>}

      </nav>

      <div className="navbar-controls">
        <ThemeToggle />
        <div className="navbar-actions">
          {user ? (
            <>
              <Link to="/profile" className="navbar-user">
                <span className="avatar">{user.avatar_url ? <img src={user.avatar_url} alt="" /> : user.name?.[0]?.toUpperCase()}</span>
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
        <button className="navbar-burger" onClick={() => setMenuOpen(!menuOpen)} aria-label="Menu" aria-expanded={menuOpen}>
          <span /><span /><span />
        </button>
      </div>
    </header>
  );
}
