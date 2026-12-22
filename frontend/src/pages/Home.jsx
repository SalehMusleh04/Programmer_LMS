import { useEffect, useLayoutEffect, useRef, useState } from "react";
import { useDispatch, useSelector } from "react-redux";
import { Link, useNavigate } from "react-router-dom";
import { Award, BookOpen, ClipboardCheck, Code2, GraduationCap, Search, Users } from "lucide-react";
import { fetchCourses, fetchHome } from "../store/coursesSlice";
import CourseCard from "../components/course/CourseCard";
import "../style/home.css";

export default function Home() {
  const dispatch = useDispatch();
  const navigate = useNavigate();
  const { user } = useSelector((state) => state.auth);
  const { home, homeLoading, homeError, list, listLoading, listError } = useSelector((state) => state.courses);
  const [search, setSearch] = useState("");
  const [activeCategory, setActiveCategory] = useState("all");
  const [visibleCategories, setVisibleCategories] = useState(0);
  const filtersRef = useRef(null);
  const measureRef = useRef(null);

  useEffect(() => { dispatch(fetchHome()); }, [dispatch]);

  useEffect(() => {
    if (activeCategory === "all") return;
    const request = dispatch(fetchCourses({ category: activeCategory }));
    return () => request.abort();
  }, [activeCategory, dispatch]);

  useLayoutEffect(() => {
    const container = filtersRef.current;
    const measure = measureRef.current;
    if (!container || !measure) return;
    const update = () => {
      const widths = Array.from(measure.children, (item) => item.getBoundingClientRect().width);
      let used = widths[0] || 0;
      let count = 0;
      for (const width of widths.slice(1)) {
        if (used + 8 + width > container.clientWidth) break;
        used += 8 + width;
        count += 1;
      }
      setVisibleCategories(count);
    };
    update();
    const observer = new ResizeObserver(update);
    observer.observe(container);
    observer.observe(measure);
    return () => observer.disconnect();
  }, [home.categories]);

  const handleSearch = (event) => {
    event.preventDefault();
    const query = search.trim();
    navigate(query ? `/courses?search=${encodeURIComponent(query)}` : "/courses");
  };

  const featured = (activeCategory === "all" ? home.courses : list).slice(0, 8);
  const loading = activeCategory === "all" ? homeLoading : listLoading;
  const error = activeCategory === "all" ? homeError : listError;

  return (
    <div className="home home-mindly">
      <section className="home-hero" aria-labelledby="home-hero-title">
        <div className="home-hero-copy">
          <p className="home-eyebrow"><span /> Programming courses with projects</p>
          <h1 id="home-hero-title">Learn to code.<br /><em>Build something real.</em></h1>
          <p className="home-hero-description">Practical lessons, coding projects, and feedback from instructors.</p>
          <div className="home-hero-actions">
            <Link to={user ? "/courses" : "/register"} className="home-action">{user ? "Explore courses" : "Start learning free"}</Link>
            <form className="home-search" onSubmit={handleSearch} role="search">
              <Search className="home-search-icon" size={17} aria-hidden="true" />
              <label className="sr-only" htmlFor="home-course-search">Search courses</label>
              <input id="home-course-search" value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Search courses" />
              <button type="submit">Search</button>
            </form>
          </div>
        </div>

        <div className="home-hero-art" aria-hidden="true">
          <div className="home-portrait-glow" />
          <div className="home-portrait-ring home-portrait-ring-one" />
          <div className="home-portrait-ring home-portrait-ring-two" />
          <img className="home-portrait" src="/athar-learning-portrait.png" alt="" />
          <div className="home-float-card home-float-card-left">
            <span className="home-float-icon home-icon-lime"><BookOpen size={16} /></span>
            <strong>Instructor-led lessons</strong>
            <small>Follow a clear course plan.</small>
          </div>
          <div className="home-float-card home-float-card-right">
            <span className="home-float-icon home-icon-peach"><Code2 size={16} /></span>
            <strong>Practice with projects</strong>
            <small>Apply what each lesson teaches.</small>
          </div>
        </div>

        <div className="home-hero-foot">
          <div className="home-stats">
            <div><strong>{home.stats?.courses ?? 0}</strong><span>Courses</span></div>
            <div><strong>{home.stats?.students ?? 0}</strong><span>Learners</span></div>
            <div><strong>{home.stats?.instructors ?? 0}</strong><span>Instructors</span></div>
          </div>
        </div>
      </section>

      {home.categories.length > 0 && <section className="home-section home-paths" id="home-paths" aria-labelledby="home-paths-title">
        <div className="home-section-heading"><p className="home-section-kicker">Find your starting point</p><h2 id="home-paths-title">What would you like to <em>make?</em></h2><p>Choose a path and let curiosity lead.</p></div>
        <div className="home-categories">{home.categories.map((category, index) => <Link className="home-category" key={category.id} to={`/courses?category=${category.id}`}><span className="home-category-index">{String(index + 1).padStart(2, "0")}</span><h3>{category.name}</h3><div><small>{category.courses_count} courses</small></div></Link>)}</div>
      </section>}

      <section className="home-section home-featured" id="home-courses" aria-labelledby="home-courses-title">
        <div className="home-section-heading"><p className="home-section-kicker">Handpicked for your next step</p><h2 id="home-courses-title">A good place to <em>begin.</em></h2><p>Explore practical courses from Athar instructors.</p><Link className="home-text-link" to="/courses">View all courses</Link></div>
        {home.categories.length > 0 && <div className="home-filters-row"><div className="home-filters-viewport" ref={filtersRef}><div className="home-filters"><button type="button" className={activeCategory === "all" ? "active" : ""} onClick={() => setActiveCategory("all")}>All courses</button>{home.categories.slice(0, visibleCategories).map((category) => <button type="button" key={category.id} className={activeCategory === category.id ? "active" : ""} onClick={() => setActiveCategory(category.id)}>{category.name}</button>)}</div><div className="home-filters home-filter-measure" ref={measureRef} aria-hidden="true"><button type="button" tabIndex={-1}>All courses</button>{home.categories.map((category) => <button type="button" tabIndex={-1} key={category.id}>{category.name}</button>)}</div></div><Link className="home-all-categories" to="/courses#categories">Browse categories</Link></div>}
        {loading && <p className="state-msg">Loading courses...</p>}{error && <p className="state-msg error">{error.message}</p>}{!loading && !error && featured.length === 0 && <p className="state-msg">No courses yet.</p>}
        {!loading && !error && <div className="course-grid">{featured.map((course) => <CourseCard key={course.id} course={course} />)}</div>}
      </section>

      <section className="home-how" id="home-how" aria-labelledby="home-how-title">
        <div className="home-how-intro"><p className="home-section-kicker">Learning that moves with you</p><h2 id="home-how-title">Turn a little<br />into <em>a lot.</em></h2><p>Start with a lesson. Keep practicing. Watch your ideas become real projects and skills you can share.</p></div>
        <div className="home-how-steps">
          <article><span className="home-step-number">01</span><span className="home-step-icon"><BookOpen size={19} /></span><h3>Learn</h3><p>Short, focused lessons help you understand the why behind the code.</p></article>
          <article><span className="home-step-number">02</span><span className="home-step-icon"><ClipboardCheck size={19} /></span><h3>Practice</h3><p>Use quizzes and coding projects to turn concepts into confidence.</p></article>
          <article><span className="home-step-number">03</span><span className="home-step-icon"><Award size={19} /></span><h3>Grow</h3><p>Track your progress and earn certificates as you move forward.</p></article>
        </div>
      </section>

      {user?.role !== "instructor" && <section className="home-cta" aria-labelledby="home-cta-title"><div><p className="home-section-kicker">For the people who teach</p><h2 id="home-cta-title">Your experience can open<br />someone else’s <em>next door.</em></h2><p>Share what you know and help learners turn curiosity into capability.</p></div><Link className="home-action" to="/register">Become an instructor</Link></section>}
    </div>
  );
}
