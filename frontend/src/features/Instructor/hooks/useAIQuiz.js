import { useEffect, useState } from "react";

export function errorMessage(error) {
  const response = error.response;
  if (!response) return "Could not reach the server. Check your connection and try again.";
  if (response.status === 401) return "Your session expired. Sign in again.";
  if (response.status === 403) return "An active instructor account is required.";
  if (response.status === 404) return "This item is no longer available.";
  const first = Object.values(response.data?.errors ?? {}).flat()[0];
  if (response.status === 422) return first || "Check your quiz settings and try again.";
  if (response.status === 409) return response.data.message;
  return "Could not complete the request. Please try again.";
}

// Use a stable loader. A new selection must never display a previous source's lessons.
export function useAIQuiz(loader, key = "") {
  const [result, setResult] = useState(null);
  const [revision, setRevision] = useState(0);
  useEffect(() => {
    if (key === null) return;
    const controller = new AbortController();
    const { signal } = controller;
    function settle(value) {
      if (!signal.aborted) setResult({ key, revision, ...value });
    }
    loader(key, signal).then(data => settle({ data }), error => settle({ error: errorMessage(error) }));
    return () => controller.abort();
  }, [loader, key, revision]);

  const current = result?.key === key && result?.revision === revision ? result : null;
  return {
    data: current?.data,
    error: current?.error,
    loading: key !== null && !current,
    retry: () => setRevision(value => value + 1),
  };
}
