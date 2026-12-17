import { useSelector } from "react-redux";

export default function InstructorHeader() {
  const user = useSelector((state) => state.auth.user);
  return <header className="instructor-header">
    <div className="header-search"><span>⌕</span><input aria-label="Search" placeholder="Search courses, learners..." /></div>
    <div className="header-actions"><button type="button" aria-label="Notifications">♧</button><div className="profile-chip"><span className="profile-avatar">{user?.name?.slice(0, 1) || "I"}</span><span><strong>{user?.name || "Instructor"}</strong><small>Instructor</small></span><b>⌄</b></div></div>
  </header>;
}
