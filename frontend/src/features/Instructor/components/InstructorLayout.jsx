import { NavLink, Outlet } from "react-router-dom";
import InstructorHeader from "./InstructorHeader";
import InstructorSidebar from "./InstructorSidebar";
import "../styles/instructor.css";

export default function InstructorLayout() {
  return (
    <div className="instructor-shell">
      <div className="instructor-topbar"><span>LearnHub Instructor Portal</span><span>Support available 24/7</span></div>
      <InstructorSidebar />
      <main className="instructor-content">
        <InstructorHeader />
        <Outlet />
      </main>
    </div>
  );
}
