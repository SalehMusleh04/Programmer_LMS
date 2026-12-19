import { useSelector } from "react-redux";
import { Link, useLocation } from "react-router-dom";

const labels = {
  students: "Students",
  reviews: "Reviews",
  profile: "My Profile",
};

export default function InstructorHeader() {
  const { pathname } = useLocation();
  const directory = pathname.match(
    /^\/instructor\/(students|reviews|profile)\/?$/,
  )?.[1];
  const user = useSelector((state) => state.auth.user);

  return (
    <header className="instructor-header">
      {directory ? (
        <strong className="il-crumb">Instructor / {labels[directory]}</strong>
      ) : (
        <div className="header-search">
          <span>⌕</span>
          <input
            aria-label="Search"
            placeholder="Search courses, learners..."
          />
        </div>
      )}
      <div className="header-actions">
        <button type="button" aria-label="Notifications">
          ♧
        </button>
        <Link to="/instructor/profile" className="profile-chip">
          <span className="profile-avatar">
            {user?.avatar ? (
              <img
                src={user.avatar}
                alt=""
                style={{
                  width: "100%",
                  height: "100%",
                  borderRadius: "50%",
                  objectFit: "cover",
                }}
              />
            ) : (
              user?.name?.slice(0, 1) || "I"
            )}
          </span>
          <span>
            <strong>{user?.name || "Instructor"}</strong>
            <small>Instructor</small>
          </span>
          <b>⌄</b>
        </Link>
      </div>
    </header>
  );
}
