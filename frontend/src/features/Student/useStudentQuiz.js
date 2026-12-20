import { useEffect, useState } from "react";
import api from "../../api/axios";
import { shouldPollAttempt } from "./studentQuizPolling.js";

export const catalogPath = courseId => "/courses/" + courseId + "/ai-quizzes";
export const attemptsPath = (courseId, quizId) => catalogPath(courseId) + "/" + quizId + "/attempts";
export { shouldPollAttempt };

export function quizError(error) {
  switch (error.response?.status) {
    case 401: return "Your session expired. Sign in again.";
    case 403: return "You can’t access this quiz right now. Check availability and your remaining attempts.";
    case 404: return "This course, quiz or attempt is unavailable for your account.";
    case 409: return "The instructor needs to update the quiz before you can start.";
    case 429: return "Too many requests. Wait a minute before trying again.";
    default: return "Couldn’t reach the quiz service. Check your connection and try again.";
  }
}

export function startAttempt(courseId, quizId, signal) {
  return api.post(attemptsPath(courseId, quizId), {}, { signal, timeout: 20000 }).then(res => res.data);
}

// GET only. Reloads and interrupted requests must never create a new attempt.
export function useStudentQuiz(path) {
  const [result, setResult] = useState(null);
  const [revision, setRevision] = useState(0);

  useEffect(() => {
    const controller = new AbortController();
    const { signal } = controller;
    let timer;
    let interval = 2500;
    const until = Date.now() + 90000;
    async function read() {
      try {
        const { data } = await api.get(path, { signal, timeout: 15000 });
        if (signal.aborted) return;
        const checking = path.endsWith("/result") && !data.delayed && Date.now() < until
          && ["submitted", "expired", "grading"].includes(data.status);
        setResult({ path, revision, data, checking, receivedAt: Date.now() });
        if (shouldPollAttempt(data.status) || checking) {
          timer = setTimeout(read, interval);
          interval = Math.min(interval + 500, 8000);
        }
      } catch (error) {
        if (!signal.aborted) setResult({ path, revision, error: quizError(error) });
      }
    }
    read();
    return () => {
      clearTimeout(timer);
      controller.abort();
    };
  }, [path, revision]);

  const current = result?.path === path && result.revision === revision ? result : null;
  return { ...current, retry: () => setRevision(n => n + 1) };
}
