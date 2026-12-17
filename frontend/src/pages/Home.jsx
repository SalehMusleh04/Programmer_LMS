import { useEffect, useState } from "react";
import { useDispatch, useSelector } from "react-redux";
import { Link, useNavigate } from "react-router-dom";
import { fetchHome } from "../store/coursesSlice";
import CourseCard from "../components/course/CourseCard";
import "../style/home.css";

// pick an icon for a category from its name (fallback: 📚)
const ICONS = {
  web: "🌐", front: "🎨", back: "🗄️", mobile: "📱", data: "📊", ai: "🤖",
  machine: "🤖", python: "🐍", java: "☕", php: "🐘", design: "✏️", security: "🔐",
  cloud: "☁️", devops: "⚙️", game: "🎮", database: "🗃️", javascript: "⚡", react: "⚛️",
};
const iconFor = (name = "") => {
  const key = Object.keys(ICONS).find((k) => name.toLowerCase().includes(k));
  return key ? ICONS[key] : "📚";
};

export default function Home() {
  const dispatch = useDispatch();
  const navigate = useNavigate();
  const { user } = useSelector((state) => state.auth);
  const { home, homeLoading, homeError } = useSelector((state) => state.courses);
  const [search, setSearch] = useState("");
  const [activeCategory, setActiveCategory] = useState("all");

  useEffect(() => {
    dispatch(fetchHome());
  }, [dispatch]);

  // the search box sends the user to the course list page with ?search=...
  const handleSearch = (e) => {
    e.preventDefault();
    const q = search.trim();
    navigate(q ? `/courses?search=${encodeURIComponent(q)}` : "/courses");
  };

  // chips above "Featured courses" filter the cards we already have
  const featured =
    activeCategory === "all"
      ? home.courses
      : home.courses.filter((c) => c.category?.id === activeCategory);

  return (
    <div className="home">
      {/* ---------- HERO (design 1: gradient frame / design 2: search bar) ---------- */}
      <section className="hero">
        <div className="hero-text">
          <span className="hero-badge">🚀 Start learning today</span>
          <h1>
            Your next big <br />
            <span>idea starts here</span>
          </h1>
          <p>Learn programming from real instructors, build real projects and earn certificates you can share.</p>

          <form className="hero-search" onSubmit={handleSearch}>
            <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true">
              <circle cx="11" cy="11" r="7" fill="none" stroke="currentColor" strokeWidth="2" />
              <line x1="16.5" y1="16.5" x2="21" y2="21" stroke="currentColor" strokeWidth="2" strokeLinecap="round" />
            </svg>
            <input
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="What do you want to learn?"
            />
            <button type="submit">Search</button>
          </form>

          {home.categories.length > 0 && (
            <div className="hero-tags">
              <span>Popular:</span>
              {home.categories.slice(0, 4).map((cat) => (
                <Link key={cat.id} to={`/courses?category=${cat.id}`}>{cat.name}</Link>
              ))}
            </div>
          )}

          {!user && (
            <Link to="/register" className="btn btn-peach">Start for free</Link>
          )}
        </div>

        {/* right side: floating cards instead of an illustration image */}
        <div className="hero-visual" aria-hidden="true">
          <div className="hero-blob" />
          <div className="float-card main">
            <div className="code-lines">
              <span style={{ width: "70%" }} />
              <span style={{ width: "45%" }} className="peach" />
              <span style={{ width: "85%" }} />
              <span style={{ width: "55%" }} className="teal" />
              <span style={{ width: "65%" }} />
            </div>
            <div className="progress"><div style={{ width: "72%" }} /></div>
            <small>Course progress 72%</small>
          </div>
          <div className="float-card badge-card">🏆 Certificate earned!</div>
          <div className="float-card rating-card">⭐ 4.9 <small>student rating</small></div>
        </div>

        {/* stats strip (design 1) */}
        <div className="hero-stats">
          <div><strong>{home.stats?.courses ?? 0}+</strong><span>Courses</span></div>
          <div><strong>{home.stats?.students ?? 0}+</strong><span>Students</span></div>
          <div><strong>{home.stats?.instructors ?? 0}+</strong><span>Instructors</span></div>
        </div>
      </section>

      {/* ---------- CATEGORIES (design 2: icon row) ---------- */}
      {home.categories.length > 0 && (
        <section className="section">
          <div className="section-head">
            <h2>Browse by category</h2>
            <Link to="/courses" className="link-more">See all →</Link>
          </div>
          <div className="category-grid">
            {home.categories.map((cat) => (
              <Link key={cat.id} to={`/courses?category=${cat.id}`} className="category-card">
                <span className="category-icon">{iconFor(cat.name)}</span>
                <strong>{cat.name}</strong>
                <small>{cat.courses_count} courses</small>
              </Link>
            ))}
          </div>
        </section>
      )}

      {/* ---------- FEATURED COURSES (design 2: chips + card grid) ---------- */}
      <section className="section">
        <div className="section-head center">
          <h2>Featured courses</h2>
          <p>The newest courses from our instructors</p>
        </div>

        {home.categories.length > 0 && (
          <div className="chips">
            <button className={activeCategory === "all" ? "chip active" : "chip"} onClick={() => setActiveCategory("all")}>
              All
            </button>
            {home.categories.map((cat) => (
              <button
                key={cat.id}
                className={activeCategory === cat.id ? "chip active" : "chip"}
                onClick={() => setActiveCategory(cat.id)}
              >
                {cat.name}
              </button>
            ))}
          </div>
        )}

        {homeLoading && <p className="state-msg">Loading courses...</p>}
        {homeError && <p className="state-msg error">{homeError.message}</p>}
        {!homeLoading && !homeError && featured.length === 0 && (
          <p className="state-msg">No courses yet.</p>
        )}

        <div className="course-grid">
          {featured.map((course) => (
            <CourseCard key={course.id} course={course} />
          ))}
        </div>

        <div className="center-btn">
          <Link to="/courses" className="btn btn-teal">Browse all courses</Link>
        </div>
      </section>

      {/* ---------- WHY US ---------- */}
      <section className="section">
        <div className="features">
          <div className="feature">
            <span>🎥</span>
            <h3>Learn at your pace</h3>
            <p>Video lessons you can watch any time, on any device.</p>
          </div>
          <div className="feature">
            <span>🧠</span>
            <h3>Quizzes & AI tips</h3>
            <p>Test yourself after each section and get smart recommendations.</p>
          </div>
          <div className="feature">
            <span>🎓</span>
            <h3>Get certified</h3>
            <p>Finish a course and download a certificate anyone can verify.</p>
          </div>
        </div>
      </section>

      {/* ---------- CTA (design 1 gradient) ---------- */}
      {user?.role !== "instructor" && (
        <section className="cta">
          <div>
            <h2>Want to teach on Programmer?</h2>
            <p>Share what you know and reach students everywhere.</p>
          </div>
          <Link to="/register" className="btn btn-white">Become an instructor</Link>
        </section>
      )}
    </div>
  );
}