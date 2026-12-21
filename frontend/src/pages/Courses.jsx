import { useEffect, useState } from "react";
import { useDispatch, useSelector } from "react-redux";
import { Link, useSearchParams } from "react-router-dom";
import { Search } from "lucide-react";
import { fetchCourses, fetchCategories } from "../store/coursesSlice";
import CourseThumbnail from "../components/course/CourseThumbnail";
import CourseEnrollmentPrice from "../components/course/CourseEnrollmentPrice";
import "../style/browse-prototype.css";

const LEVELS = ["beginner", "intermediate", "advanced"];
const SORTS = [["newest", "Newest"], ["popular", "Most popular"], ["rating", "Highest rated"], ["price_low", "Price: low to high"], ["price_high", "Price: high to low"]];

function BrowseCard({ course }) {
  return <article className="browse-card">
    <Link className="browse-card-cover" to={`/courses/${course.id}`} aria-label={`View ${course.title}`}>
      <CourseThumbnail src={course.thumbnail} title={course.title} className="browse-card-image" placeholderClassName="browse-card-placeholder" />
      <span className="browse-card-badge">{course.category?.name || "Course"}</span>
      {Number(course.reviews_count) > 0 && <span className="browse-card-rating">{Number(course.rating || 0).toFixed(1)} ★</span>}
      {course.level && <span className="browse-card-level">{course.level}</span>}
    </Link>
    <div className="browse-card-body">
      <div><p className="browse-card-category">{course.category?.name || "Course"}</p><Link className="browse-card-title" to={`/courses/${course.id}`}>{course.title}</Link></div>
      <div className="browse-card-footer">
        {course.instructor ? <Link className="browse-card-instructor" to={`/instructors/${course.instructor.id}`}><span>{course.instructor.name?.trim()?.[0]?.toUpperCase()}</span>{course.instructor.name}</Link> : <span />}
        <CourseEnrollmentPrice course={course} />
      </div>
    </div>
  </article>;
}

export default function Courses() {
  const dispatch = useDispatch();
  const { list, meta, listLoading, listError, categories } = useSelector((state) => state.courses);
  const [searchParams, setSearchParams] = useSearchParams();
  const queryString = searchParams.toString();
  const urlSearch = searchParams.get("search") ?? "";
  const [search, setSearch] = useState(urlSearch);
  const [moreFilters, setMoreFilters] = useState(false);

  const updateParam = (key, value) => setSearchParams((previous) => {
    const next = new URLSearchParams(previous);
    if (value === "" || value == null) next.delete(key); else next.set(key, value);
    if (key !== "page") next.delete("page");
    return next;
  });
  const clearFilters = () => { setSearch(""); setSearchParams({}); };

  useEffect(() => { dispatch(fetchCategories()); }, [dispatch]);
  useEffect(() => {
    const request = dispatch(fetchCourses(Object.fromEntries(new URLSearchParams(queryString))));
    return () => request.abort();
  }, [dispatch, queryString]);
  useEffect(() => { setSearch(urlSearch); }, [urlSearch]);
  useEffect(() => {
    const timer = setTimeout(() => { if (search.trim() !== urlSearch) updateParam("search", search.trim()); }, 400);
    return () => clearTimeout(timer);
    // The URL updates only after the user stops typing.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [search]);

  const category = searchParams.get("category") ?? "";
  const level = searchParams.get("level") ?? "";
  const hasFilters = [...searchParams.keys()].some((key) => !["page", "sort"].includes(key));
  const goToPage = (page) => { updateParam("page", page); window.scrollTo({ top: 0, behavior: "smooth" }); };

  return <section className="browse-page">
    <header className="browse-header">
      <div><h1>Explore courses</h1><p>Find the right course for where you want to go.</p></div>
      <label className="browse-search"><Search size={16} aria-hidden="true" /><span className="browse-sr-only">Search courses or instructors</span><input value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Search courses or instructors..." /></label>
    </header>
    <div className="browse-filter-bar" id="categories">
      <div className="browse-pills" aria-label="Course categories">
        <button type="button" aria-pressed={!category} onClick={() => updateParam("category", "")}>All</button>
        {categories.map((item) => <button type="button" key={item.id} aria-pressed={category === String(item.id)} onClick={() => updateParam("category", item.id)}>{item.name}</button>)}
      </div>
      <div className="browse-filter-actions"><label><span className="browse-sr-only">Course level</span><select value={level} onChange={(event) => updateParam("level", event.target.value)}><option value="">All Levels</option>{LEVELS.map((item) => <option key={item} value={item}>{item[0].toUpperCase() + item.slice(1)}</option>)}</select></label><button type="button" className="browse-more" onClick={() => setMoreFilters(!moreFilters)} aria-expanded={moreFilters}>More filters</button></div>
    </div>
    {moreFilters && <div className="browse-extra-filters">
      <label>Price<select value={searchParams.get("price") ?? ""} onChange={(event) => updateParam("price", event.target.value)}><option value="">All prices</option><option value="free">Free</option><option value="paid">Paid</option></select></label>
      <label>Rating<select value={searchParams.get("rating") ?? ""} onChange={(event) => updateParam("rating", event.target.value)}><option value="">Any rating</option>{[4, 3, 2].map((rating) => <option key={rating} value={rating}>{rating} stars & up</option>)}</select></label>
      <label>Sort by<select value={searchParams.get("sort") ?? "newest"} onChange={(event) => updateParam("sort", event.target.value === "newest" ? "" : event.target.value)}>{SORTS.map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></label>
      {hasFilters && <button type="button" className="browse-clear" onClick={clearFilters}>Clear filters</button>}
    </div>}
    <p className="browse-meta" aria-live="polite">{listLoading ? "Searching..." : `${meta.total} ${meta.total === 1 ? "course" : "courses"} found`}</p>
    {listError && <p role="alert" className="state-msg error">{listError.message || "Could not load courses."}</p>}
    {!listLoading && !listError && !list.length && <div className="browse-empty">No courses found. Try another search or filter.{hasFilters && <button type="button" onClick={clearFilters}>Clear filters</button>}</div>}
    <div className={`browse-grid${listLoading ? " is-loading" : ""}`}>{list.map((course) => <BrowseCard key={course.id} course={course} />)}</div>
    {meta.last_page > 1 && <nav className="browse-pagination" aria-label="Course pages"><button disabled={meta.current_page === 1} onClick={() => goToPage(meta.current_page - 1)}>Previous</button>{Array.from({ length: meta.last_page }, (_, index) => index + 1).map((page) => <button key={page} aria-current={page === meta.current_page ? "page" : undefined} onClick={() => goToPage(page)}>{page}</button>)}<button disabled={meta.current_page === meta.last_page} onClick={() => goToPage(meta.current_page + 1)}>Next</button></nav>}
  </section>;
}
