import { useEffect, useState } from "react";
import { useDispatch, useSelector } from "react-redux";
import { useLocation, useSearchParams } from "react-router-dom";
import { fetchCourses, fetchCategories } from "../store/coursesSlice";
import CourseCard from "../components/course/CourseCard";
import "../style/courses.css";

const LEVELS = ["beginner", "intermediate", "advanced"];
const SORTS = [
  { value: "newest", label: "Newest" },
  { value: "popular", label: "Most popular" },
  { value: "rating", label: "Highest rated" },
  { value: "price_low", label: "Price: low to high" },
  { value: "price_high", label: "Price: high to low" },
];

export default function Courses() {
  const dispatch = useDispatch();
  const location = useLocation();
  const { list, meta, listLoading, listError, categories } = useSelector((state) => state.courses);

  // The URL is the "source of truth" for filters: /courses?search=react&level=beginner&page=2
  // -> the user can refresh / share the link and keep the same results
  const [searchParams, setSearchParams] = useSearchParams();
  const queryString = searchParams.toString();
  const urlSearch = searchParams.get("search") ?? "";

  const [search, setSearch] = useState(urlSearch); // what the user is typing
  const [showFilters, setShowFilters] = useState(location.hash === "#categories"); // mobile only

  useEffect(() => {
    if (location.hash === "#categories") setShowFilters(true);
  }, [location.hash]);

  // change one filter in the URL (and go back to page 1)
  const updateParam = (key, value) => {
    setSearchParams((prev) => {
      const next = new URLSearchParams(prev);
      if (value === "" || value === null || value === undefined) next.delete(key);
      else next.set(key, value);
      if (key !== "page") next.delete("page");
      return next;
    });
  };

  const clearFilters = () => {
    setSearch("");
    setSearchParams({});
  };

  // categories for the sidebar (once)
  useEffect(() => {
    dispatch(fetchCategories());
  }, [dispatch]);

  // every time the URL changes -> fetch courses again
  useEffect(() => {
    const params = Object.fromEntries(new URLSearchParams(queryString));
    const request = dispatch(fetchCourses(params));
    return () => request.abort(); // cancel the old request if the filters changed fast
  }, [dispatch, queryString]);

  // if the URL search changes from outside (e.g. the home page search) -> update the input
  useEffect(() => {
    setSearch(urlSearch);
  }, [urlSearch]);

  // debounce: wait 400ms after the user stops typing, then update the URL
  useEffect(() => {
    const timer = setTimeout(() => {
      if (search.trim() !== urlSearch) updateParam("search", search.trim());
    }, 400);
    return () => clearTimeout(timer);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [search]);

  const goToPage = (page) => {
    updateParam("page", page);
    window.scrollTo({ top: 0, behavior: "smooth" });
  };

  const current = {
    category: searchParams.get("category") ?? "",
    level: searchParams.get("level") ?? "",
    price: searchParams.get("price") ?? "",
    rating: searchParams.get("rating") ?? "",
    sort: searchParams.get("sort") ?? "newest",
  };
  const hasFilters = queryString.replace(/(^|&)(page|sort)=[^&]*/g, "") !== "";
  const categoryName = categories.find((c) => String(c.id) === current.category)?.name;

  return (
    <div className="courses-page">
      {/* ---------- header with search (same style as the home hero) ---------- */}
      <section className="courses-header">
        <h1>Explore courses</h1>
        <p>Find the right course for you from {meta.total} courses</p>
        <div className="hero-search">
          <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true">
            <circle cx="11" cy="11" r="7" fill="none" stroke="currentColor" strokeWidth="2" />
            <line x1="16.5" y1="16.5" x2="21" y2="21" stroke="currentColor" strokeWidth="2" strokeLinecap="round" />
          </svg>
          <input
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search by course or instructor..."
          />
          {search && (
            <button type="button" className="search-clear" onClick={() => setSearch("")} aria-label="Clear">✕</button>
          )}
        </div>
      </section>

      <div className="courses-layout">
        {/* ---------- sidebar filters ---------- */}
        <aside className={`filters ${showFilters ? "open" : ""}`}>
          <div className="filters-head">
            <h3>Filters</h3>
            {hasFilters && <button className="link-btn" onClick={clearFilters}>Clear all</button>}
          </div>

          <div className="filter-group" id="categories">
            <h4>Category</h4>
            <label>
              <input type="radio" name="category" checked={current.category === ""} onChange={() => updateParam("category", "")} />
              All categories
            </label>
            {categories.map((cat) => (
              <label key={cat.id}>
                <input
                  type="radio"
                  name="category"
                  checked={current.category === String(cat.id)}
                  onChange={() => updateParam("category", cat.id)}
                />
                {cat.name}
                <small>{cat.courses_count}</small>
              </label>
            ))}
          </div>

          <div className="filter-group">
            <h4>Level</h4>
            <label>
              <input type="radio" name="level" checked={current.level === ""} onChange={() => updateParam("level", "")} />
              All levels
            </label>
            {LEVELS.map((level) => (
              <label key={level} className="capitalize">
                <input type="radio" name="level" checked={current.level === level} onChange={() => updateParam("level", level)} />
                {level}
              </label>
            ))}
          </div>

          <div className="filter-group">
            <h4>Price</h4>
            <div className="segmented">
              {[["", "All"], ["free", "Free"], ["paid", "Paid"]].map(([value, label]) => (
                <button
                  key={label}
                  className={current.price === value ? "active" : ""}
                  onClick={() => updateParam("price", value)}
                >
                  {label}
                </button>
              ))}
            </div>
          </div>

          <div className="filter-group">
            <h4>Rating</h4>
            {[4, 3, 2].map((r) => (
              <label key={r}>
                <input type="radio" name="rating" checked={current.rating === String(r)} onChange={() => updateParam("rating", r)} />
                <span className="stars"><span className="on">{"★".repeat(r)}</span>{"★".repeat(5 - r)}</span>
                & up
              </label>
            ))}
            {current.rating && <button className="link-btn" onClick={() => updateParam("rating", "")}>Any rating</button>}
          </div>
        </aside>

        {/* ---------- results ---------- */}
        <section className="results">
          <div className="results-bar">
            <button className="btn btn-outline btn-sm filters-toggle" onClick={() => setShowFilters(!showFilters)}>
              {showFilters ? "Hide filters" : "Filters"}
            </button>
            <span className="results-count">
              {listLoading ? "Searching..." : `${meta.total} results`}
            </span>
            <select value={current.sort} onChange={(e) => updateParam("sort", e.target.value === "newest" ? "" : e.target.value)}>
              {SORTS.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}
            </select>
          </div>

          {/* chips showing the active filters (click ✕ to remove one) */}
          {hasFilters && (
            <div className="active-filters">
              {urlSearch && <button onClick={() => { setSearch(""); updateParam("search", ""); }}>"{urlSearch}" ✕</button>}
              {categoryName && <button onClick={() => updateParam("category", "")}>{categoryName} ✕</button>}
              {current.level && <button className="capitalize" onClick={() => updateParam("level", "")}>{current.level} ✕</button>}
              {current.price && <button className="capitalize" onClick={() => updateParam("price", "")}>{current.price} ✕</button>}
              {current.rating && <button onClick={() => updateParam("rating", "")}>{current.rating}★ & up ✕</button>}
            </div>
          )}

          {listError && <p className="state-msg error">{listError.message}</p>}

          {!listLoading && !listError && list.length === 0 && (
            <div className="empty">
              
              <h3>No courses found</h3>
              <p>Try another word or remove some filters.</p>
              {hasFilters && <button className="btn btn-teal btn-sm" onClick={clearFilters}>Clear filters</button>}
            </div>
          )}

          <div className={`course-grid ${listLoading ? "loading" : ""}`}>
            {list.map((course) => <CourseCard key={course.id} course={course} />)}
          </div>

          {/* ---------- pagination ---------- */}
          {meta.last_page > 1 && (
            <div className="pagination">
              <button disabled={meta.current_page === 1} onClick={() => goToPage(meta.current_page - 1)}>‹</button>
              {Array.from({ length: meta.last_page }, (_, i) => i + 1).map((page) => (
                <button
                  key={page}
                  className={page === meta.current_page ? "active" : ""}
                  onClick={() => goToPage(page)}
                >
                  {page}
                </button>
              ))}
              <button disabled={meta.current_page === meta.last_page} onClick={() => goToPage(meta.current_page + 1)}>›</button>
            </div>
          )}
        </section>
      </div>
    </div>
  );
}
