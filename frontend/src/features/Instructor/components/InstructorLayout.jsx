import { Outlet } from "react-router-dom";
import InstructorHeader from "./InstructorHeader";
import InstructorSidebar from "./InstructorSidebar";
import "../styles/instructor.css";
import "../styles/instructorDashboard.css";

export default function InstructorLayout() {
  return (
    <div className="instructor-shell">
      <div className="instructor-topbar"><span>LearnHub Instructor Portal</span><span>Support available 24/7</span></div>
      <InstructorSidebar />
      <div className="instructor-content">
        <InstructorHeader />
        <Outlet />
      </div>
    </div>
  );
}
