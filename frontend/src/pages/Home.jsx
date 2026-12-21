import { useEffect, useLayoutEffect, useRef, useState } from "react";
import { useDispatch, useSelector } from "react-redux";
import { Link, useNavigate } from "react-router-dom";
import { Search } from "lucide-react";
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
  const [motionPaused, setMotionPaused] = useState(false);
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
    <div className="studio-home">
      <div className={`story ${motionPaused ? "story-paused" : ""}`}>
        <section className="story-panel story-opening" id="story-start">
          <div className="story-giant" aria-hidden="true">ATHAR.</div><div className="story-atmosphere" aria-hidden="true" /><div className="story-object story-object-main" aria-hidden="true" />
          <div className="story-copy"><h1>Your next idea<br /><em>starts with code.</em></h1><p>Learn to code. Build with purpose. Leave your mark.</p><Link className="story-button" to={user ? "/courses" : "/register"}>{user ? "Explore courses" : "Start learning"}</Link></div>
          <div className="story-side-note"><strong>{home.stats?.courses ?? 0}</strong><span>courses to explore</span></div>
          <button className="story-motion-control" type="button" onClick={() => setMotionPaused((value) => !value)} aria-pressed={motionPaused}>{motionPaused ? "Resume motion" : "Pause motion"}</button>
        </section>
      </div>
      <section className="studio-discover"><div><h2>Find what you want to learn.</h2><p>Start with a subject, a skill, or an idea.</p></div><form className="studio-search" onSubmit={handleSearch}><Search size={20} aria-hidden="true"/><label className="studio-sr-only" htmlFor="home-course-search">Search courses</label><input id="home-course-search" value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Search for a course"/><button type="submit">Search</button></form></section>
      <section className="studio-section home-courses-section"><div className="studio-section-heading"><div><h2>Explore courses</h2><p>Choose a course and start learning.</p></div><Link to="/courses">View all courses</Link></div>
        {home.categories.length > 0 && <div className="home-filters-row"><div className="home-filters-viewport" ref={filtersRef}><div className="home-filters"><button type="button" className={activeCategory === "all" ? "active" : ""} onClick={() => setActiveCategory("all")}>All</button>{home.categories.slice(0, visibleCategories).map((category) => <button type="button" key={category.id} className={activeCategory === category.id ? "active" : ""} onClick={() => setActiveCategory(category.id)}>{category.name}</button>)}</div><div className="home-filters home-filter-measure" ref={measureRef} aria-hidden="true"><button type="button" tabIndex={-1}>All</button>{home.categories.map((category) => <button type="button" tabIndex={-1} key={category.id}>{category.name}</button>)}</div></div><Link className="home-all-categories" to="/courses#categories">All categories</Link></div>}
        {loading && <p className="state-msg">Loading courses...</p>}{error && <p className="state-msg error">{error.message}</p>}{!loading && !error && featured.length === 0 && <p className="state-msg">No courses yet.</p>}{!loading && !error && <div className="course-grid">{featured.map((course) => <CourseCard key={course.id} course={course} />)}</div>}
      </section>
    </div>
  );
}
