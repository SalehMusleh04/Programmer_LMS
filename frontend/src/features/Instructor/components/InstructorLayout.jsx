import { Link, NavLink, Outlet, useNavigate } from "react-router-dom";
import { useDispatch, useSelector } from "react-redux";
import { logout } from "../../../store/authSlice";
import Icon from "./InstructorIcon";
import "../styles/instructor.css";

export default function InstructorLayout() {
  const user = useSelector(state => state.auth.user);
  const dispatch = useDispatch();
  const navigate = useNavigate();

  async function signOut() {
    await dispatch(logout());
    navigate("/login", { replace: true });
  }

  return (
    <div className="instructor-shell">
      <header className="instructor-bar">
        <div>
          <Link to="/" className="navbar-logo"><span className="logo-mark">{"</>"}</span>Programmer</Link>
          <nav aria-label="Instructor navigation">
            <NavLink to="/instructor" end><Icon name="overview" />Overview</NavLink>
            <NavLink to="/instructor/courses"><Icon name="book" />My Courses</NavLink>
            <NavLink to="/instructor/quizzes"><Icon name="quiz" />AI Quizzes</NavLink>
          </nav>
          <div className="instructor-user">
            <span className="avatar">{user.name.slice(0, 1).toUpperCase()}</span>
            <div><strong>{user.name}</strong><small>Instructor</small></div>
            <button type="button" aria-label="Log out" title="Log out" onClick={signOut}><Icon name="logout" /></button>
          </div>
        </div>
      </header>
      <Outlet />
    </div>
  );
}
