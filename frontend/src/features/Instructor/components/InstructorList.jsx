import { ChevronLeft, ChevronRight, RotateCcw, Search } from "lucide-react";
import "../styles/instructorList.css";

export function Filters({ list, placeholder, children, sorts }) {
  const { search, setSearch, filters, courses, update, reset, active } = list;
  return <div className="il-tools" role="search" aria-label={placeholder}>
    <label className="il-search">
      <span>Search</span>
      <Search size={17} aria-hidden="true" />
      <input type="search" maxLength={120} value={search} placeholder={placeholder}
        onChange={e => setSearch(e.target.value)} />
    </label>
    {filters.type !== "instructor" && <label>Course
      <select value={filters.courseId || ""} onChange={e => update({ courseId: e.target.value })}>
        <option value="">All courses</option>
        {courses.map(course => <option key={course.id} value={course.id}>{course.title}</option>)}
      </select>
    </label>}
    {children}
    <label>Sort by
      <select value={filters.sort || ""} onChange={e => update({ sort: e.target.value })}>
        {Object.entries(sorts).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
      </select>
    </label>
    <button className="il-reset" disabled={!active} onClick={reset}><RotateCcw size={15} aria-hidden="true" />Reset</button>
  </div>;
}

export function ListResults({ list, meta, noun, children }) {
  if (list.loading) return <div role="status" className="il-message">Loading {noun}…</div>;
  if (list.error) return <div role="alert" className="il-message">
    Couldn’t load {noun}. <button onClick={list.retry}>Try again</button>
  </div>;
  if (!meta.total) return <div role="status" className="il-message">
    {list.active ? <>No {noun} match these filters. <button onClick={list.reset}>Clear filters</button></> : "No " + noun + " yet."}
  </div>;
  function go(page) {
    list.update({ page });
    document.querySelector(".il-tools input")?.focus({ preventScroll: true });
    window.scrollTo(0, 0);
  }
  return <>
    <div className="il-count" role="status">Showing {meta.from}–{meta.to} of {meta.total} {meta.total === 1 ? noun.slice(0, -1) : noun}</div>
    {children}
    {meta.last_page > 1 && <nav className="pagination" aria-label={noun + " pages"}>
      <button disabled={meta.current_page <= 1} onClick={() => go(meta.current_page - 1)}><ChevronLeft size={16} /> Previous</button>
      <span>{meta.current_page} / {meta.last_page}</span>
      <button disabled={meta.current_page >= meta.last_page} onClick={() => go(meta.current_page + 1)}>Next <ChevronRight size={16} /></button>
    </nav>}
  </>;
}

export function Person({ person, children }) {
  return <div className="student-cell">
    {person.avatar_url ? <img src={person.avatar_url} alt="" />
      : <span className="avatar-fallback" aria-hidden="true">{person.name?.[0] || "?"}</span>}
    <div><strong dir="auto">{person.name || "Former student"}</strong><small>{children}</small></div>
  </div>;
}
