import { NavLink } from "react-router-dom";

export default function InstructorSidebar() {
  return <aside className="instructor-sidebar">
    <div className="instructor-brand"><span className="brand-symbol">◆</span><strong>LEARN<span>HUB</span></strong></div>
    <small className="sidebar-caption">INSTRUCTOR SPACE</small>
    <nav aria-label="Instructor navigation">
      <NavLink end to="/instructor"><span>⌂</span> Overview</NavLink>
      <NavLink to="/instructor/courses"><span>▣</span> My Courses</NavLink>
      <button type="button" disabled><span>♙</span> Students <em>Soon</em></button>
      <button type="button" disabled><span>★</span> Reviews <em>Soon</em></button>
      <button type="button" disabled><span>◔</span> Earnings <em>Soon</em></button>
    </nav>
    <div className="sidebar-footer"><span>⚙</span> Settings</div>
  </aside>;
}
