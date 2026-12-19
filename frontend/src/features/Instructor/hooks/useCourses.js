import { useEffect, useState } from "react";
import { fetchInstructorCourses } from "../api/coursesApi";

export function useCourses(params, reloadKey = 0) {
  const [state, setState] = useState({ loading: true, data: null, error: null });
  const query = new URLSearchParams(params).toString();

  useEffect(() => {
    const controller = new AbortController();
    setState({ loading: true, data: null, error: null });
    fetchInstructorCourses(params, controller.signal)
      .then((data) => setState({ loading: false, data, error: null }))
      .catch((error) => {
        if (error.name !== "CanceledError" && error.name !== "AbortError") {
          setState({ loading: false, data: null, error: true });
        }
      });
    return () => controller.abort();
  }, [query, reloadKey]);

  return state;
}
