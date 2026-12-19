import { NavLink, useNavigate } from "react-router-dom";
import { useDispatch } from "react-redux";
import { logout } from "../../../store/authSlice";
import Icon from "./InstructorIcon";

export default function InstructorSidebar() {
  const dispatch = useDispatch();
  const navigate = useNavigate();

  async function signOut() {
    await dispatch(logout());
    navigate("/login", { replace: true });
  }

  return (
    <aside className="instructor-sidebar">
      <div className="instructor-brand">
        <span className="brand-symbol">◆</span>
        <strong>
          LEARN<span>HUB</span>
        </strong>
      </div>
      <small className="sidebar-caption">INSTRUCTOR SPACE</small>
      <nav aria-label="Instructor navigation">
        <NavLink end to="/instructor">
          <span>⌂</span> Overview
        </NavLink>
        <NavLink to="/instructor/courses">
          <span>▣</span> My Courses
        </NavLink>
        <NavLink to="/instructor/quizzes">
          <Icon name="quiz" /> AI Quizzes
        </NavLink>
        <NavLink to="/instructor/students">
          <span>♙</span> Students
        </NavLink>
        <NavLink to="/instructor/reviews">
          <span>★</span> Reviews
        </NavLink>
        <button type="button" disabled>
          <span>◔</span> Earnings <em>Soon</em>
        </button>
        <button type="button" onClick={signOut}>
          <Icon name="logout" /> Log out
        </button>
      </nav>
      <NavLink to="/instructor/profile" className="sidebar-footer">
        <span>⚙</span> My Profile
      </NavLink>
    </aside>
  );
}
