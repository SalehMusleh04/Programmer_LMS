import { useEffect, useState } from "react";

export function useInstructorList(fetchData) {
  const [filters, setFilters] = useState({ page: 1 });
  const [search, setSearch] = useState("");
  const [result, setResult] = useState(null);
  const [attempt, setAttempt] = useState(0);
  const [courses, setCourses] = useState([]);

  useEffect(() => {
    const timer = setTimeout(() => {
      setFilters(previous => (previous.search || "") === search.trim()
        ? previous : { ...previous, search: search.trim(), page: 1 });
    }, 300);
    return () => clearTimeout(timer);
  }, [search]);

  useEffect(() => {
    const controller = new AbortController();
    fetchData(filters, controller.signal).then(data => {
      if (controller.signal.aborted) return;
      setCourses(data.courses);
      setResult({ data, filters, attempt });
    }).catch(() => {
      if (!controller.signal.aborted) setResult({ error: true, filters, attempt });
    });
    return () => controller.abort();
  }, [filters, attempt, fetchData]);

  const current = result?.filters === filters && result.attempt === attempt ? result : null;
  function update(changes) {
    setFilters(previous => ({ ...previous, page: 1, ...changes }));
  }
  function reset() {
    setSearch("");
    setFilters({ page: 1 });
  }
  return {
    ...current, filters, update, search, setSearch, reset, courses, loading: !current,
    active: !!search || Object.entries(filters).some(([key, value]) => key !== "page" && value),
    retry: () => setAttempt(count => count + 1),
  };
}

export function dateLabel(value) {
  return value ? new Date(value).toLocaleDateString("en", { month: "short", day: "numeric", year: "numeric" }) : "—";
}
