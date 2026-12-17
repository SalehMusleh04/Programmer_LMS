import { NavLink, Outlet } from "react-router-dom";

export default function InstructorLayout() {
  return (
    <div>
      <nav aria-label="Instructor navigation">
        <NavLink to="/instructor">Overview</NavLink>
        <NavLink to="/instructor/courses">My Courses</NavLink>
      </nav>
      <Outlet />
    </div>
  );
}
