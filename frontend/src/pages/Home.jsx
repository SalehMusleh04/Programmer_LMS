import { useEffect, useLayoutEffect, useRef, useState } from "react";
import { useDispatch, useSelector } from "react-redux";
import { Link, useNavigate } from "react-router-dom";
import { ArrowRight, BookOpen, Award, ClipboardCheck, GraduationCap, Search, Users } from "lucide-react";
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
    <div className="home">
      <section className="home-hero">
        <div className="home-hero-top"><span>LEARN. BUILD. GROW.</span></div>
        <div className="home-hero-title">ATHAR<span>.</span></div>
        <div className="home-hero-content">
          <div><h1>Your next big idea starts here.</h1><p>Learn programming from real instructors, build real projects and earn certificates you can share.</p><Link to={user ? "/courses" : "/register"} className="home-action">{user ? "Explore courses" : "Start learning"}<ArrowRight size={18} /></Link></div>
          <form className="home-search" onSubmit={handleSearch}><label htmlFor="home-course-search">Find your next course</label><div><Search size={19} aria-hidden="true" /><input id="home-course-search" value={search} onChange={(event) => setSearch(event.target.value)} placeholder="What do you want to learn?" /><button type="submit" aria-label="Search courses"><ArrowRight size={20} /></button></div></form>
        </div>
        <div className="home-stats"><div><BookOpen aria-hidden="true" /><div><strong>{home.stats?.courses ?? 0}</strong><span>Courses</span></div></div><div><Users aria-hidden="true" /><div><strong>{home.stats?.students ?? 0}</strong><span>Students</span></div></div><div><GraduationCap aria-hidden="true" /><div><strong>{home.stats?.instructors ?? 0}</strong><span>Instructors</span></div></div></div>
      </section>

      {home.categories.length > 0 && <section className="home-section"><div className="home-section-heading"><div><h2>Pick your path.</h2></div><Link className="home-text-link" to="/courses">All courses <ArrowRight size={17} /></Link></div><div className="home-categories">{home.categories.map((category, index) => <Link className="home-category" key={category.id} to={`/courses?category=${category.id}`}><span>{String(index + 1).padStart(2, "0")}</span><h3>{category.name}</h3><div><small>{category.courses_count} courses</small><ArrowRight size={18} /></div></Link>)}</div></section>}

      <section className="home-section"><div className="home-section-heading"><div><h2>Find your next course.</h2><p>The newest courses from our instructors.</p></div><Link className="home-text-link" to="/courses">View all courses <ArrowRight size={17} /></Link></div>
        {home.categories.length > 0 && <div className="home-filters-row"><div className="home-filters-viewport" ref={filtersRef}><div className="home-filters"><button className={activeCategory === "all" ? "active" : ""} onClick={() => setActiveCategory("all")}>All</button>{home.categories.slice(0, visibleCategories).map((category) => <button key={category.id} className={activeCategory === category.id ? "active" : ""} onClick={() => setActiveCategory(category.id)}>{category.name}</button>)}</div><div className="home-filters home-filter-measure" ref={measureRef} aria-hidden="true"><button type="button" tabIndex={-1}>All</button>{home.categories.map((category) => <button type="button" tabIndex={-1} key={category.id}>{category.name}</button>)}</div></div><Link className="home-all-categories" to="/courses#categories">Full categories <ArrowRight size={15} /></Link></div>}
        {loading && <p className="state-msg">Loading courses...</p>}{error && <p className="state-msg error">{error.message}</p>}{!loading && !error && featured.length === 0 && <p className="state-msg">No courses yet.</p>}
        {!loading && !error && <div className="course-grid">{featured.map((course) => <CourseCard key={course.id} course={course} />)}</div>}
      </section>
      <div className="home-story-grid">
        <section className="home-section home-benefits"><div className="home-section-heading"><div><h2>Learn it. Build it.</h2></div></div><div className="home-benefits-grid"><article><BookOpen /><span>01</span><h3>Learn at your pace</h3><p>Video lessons you can watch any time, on any device.</p></article><article><ClipboardCheck /><span>02</span><h3>Practice your skills</h3><p>Test what you know with quizzes and real projects.</p></article><article><Award /><span>03</span><h3>Get certified</h3><p>Finish a course and download a certificate anyone can verify.</p></article></div></section>
        {user?.role !== "instructor" && <section className="home-cta"><div><h2>Teach what you love.</h2><p>Share what you know and reach students everywhere.</p></div><Link className="home-action" to="/register">Become an instructor <ArrowRight size={18} /></Link></section>}
      </div>
    </div>
  );
}
