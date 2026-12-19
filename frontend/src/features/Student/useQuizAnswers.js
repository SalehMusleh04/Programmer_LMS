import { useEffect, useEffectEvent, useRef, useState } from "react";
import api from "../../api/axios";
import { quizError } from "./useStudentQuiz";

const bytes = value => new TextEncoder().encode(value).length;
export const answerValue = value => typeof value === "string" && !value.trim() ? null : value;
export const isProgram = type => type === "write_code" || type === "debug_code";

function answerError(error, submitting) {
  if (error.response?.status === 409) return "This attempt changed in another tab. Copy your edits before reloading the saved answers.";
  if (error.response?.status === 422) return "Check your answer format and size before trying again.";
  if ([401, 403, 404, 429].includes(error.response?.status)) return quizError(error);
  return submitting ? "Submission wasn’t confirmed. Check your connection and submit again."
    : "Changes haven’t been saved. Check your connection and retry.";
}

// One writer per attempt. Keep a newer local edit when an older request finishes.
export default function useQuizAnswers(path, questions, deadline) {
  const [drafts, setDrafts] = useState(() => Object.fromEntries(questions.map(q => [q.id, q.student_answer])));
  const [saving, setSaving] = useState(false);
  const [saved, setSaved] = useState(() => questions.some(q => q.revision > 0));
  const [submitError, setSubmitError] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [closed, setClosed] = useState(null);
  const [error, setError] = useState("");
  const [conflict, setConflict] = useState(false);
  const queueRef = useRef({
    pending: new Map(), revisions: new Map(questions.map(q => [q.id, q.revision])),
    request: null, timer: null, firstEditAt: null, locked: false, conflict: false,
  });
  const mounted = useRef(true);

  function change(question, value) {
    const queue = queueRef.current;
    if (queue.locked) return;
    setSubmitError(false);
    setDrafts(current => ({ ...current, [question.id]: value }));
    queue.pending.set(question.id, { question, value });
    if (queue.conflict) return;
    setSaving(true);
    setError("");
    clearTimeout(queue.timer);
    // Continuous typing should still reach the server before the timer runs out.
    const now = Date.now();
    queue.firstEditAt ??= now;
    const delay = Math.min(typeof value === "string" ? 500 : 100, queue.firstEditAt + 2000 - now, deadline - now - 2000);
    queue.timer = setTimeout(() => flush(), Math.max(0, delay));
  }

  async function write(final) {
    const queue = queueRef.current;
    do {
      const batch = [];
      let invalid = "";
      let size = 32;
      for (const [question_id, edit] of queue.pending) {
        const { question } = edit;
        const value = answerValue(edit.value);
        const limit = isProgram(question.type) ? 65536 : 16384;
        if (typeof value === "string" && (bytes(value) > limit || value.includes("\0"))) {
          invalid ||= "Question " + question.order + " contains a null character or exceeds " + limit / 1024 + " KiB. Edit it to save this answer.";
          continue;
        }
        const answer = { question_id, revision: queue.revisions.get(question_id), value };
        size += bytes(JSON.stringify(answer)) + 1;
        if (size > 1024 * 1024 || batch.length === 100) break;
        batch.push({ answer, edit });
      }

      if (invalid && batch.length === 0) {
        setError(invalid);
        return false;
      }
      const submit = final && batch.length === queue.pending.size;
      const payload = batch.length ? { answers: batch.map(item => item.answer) } : {};
      try {
        const { data } = await api.request({
          method: submit ? "post" : "put", url: path + (submit ? "/submit" : "/answers"),
          data: payload, timeout: 15000,
        });
        if (data.status !== "in_progress") {
          queue.locked = true;
          queue.pending.clear();
          setClosed(data.status);
          return true;
        }
        setSaved(true);
        for (const item of data.saved) queue.revisions.set(item.question_id, item.revision);
        for (const { answer, edit } of batch) {
          if (queue.pending.get(answer.question_id) === edit) queue.pending.delete(answer.question_id);
        }
        if (invalid && queue.pending.size && !final && !document.hidden && mounted.current) {
          setError(invalid);
          return false;
        }
      } catch (err) {
        if (err.response?.data?.status === "expired") {
          queue.locked = true;
          queue.pending.clear();
          setClosed("expired");
          return false;
        }
        queue.conflict = err.response?.status === 409;
        setConflict(queue.conflict);
        setSubmitError(submit);
        setError(answerError(err, submit));
        return false;
      }
    } while (queue.pending.size && (final || !mounted.current || document.hidden));
    return true;
  }

  async function flush(final = false) {
    const queue = queueRef.current;
    if (queue.locked || queue.conflict) return false;
    if (final) {
      queue.locked = true;
      setSubmitting(true);
    }
    clearTimeout(queue.timer);
    queue.firstEditAt = null;
    if (queue.request) await queue.request;
    if (queue.conflict || (!final && (queue.locked || queue.request))) {
      if (final) { queue.locked = false; setSubmitting(false); }
      return false;
    }
    if (!queue.pending.size && !final) return true;
    setSaving(true);
    setError("");
    setSubmitError(false);
    queue.request = write(final);
    const ok = await queue.request;
    queue.request = null;
    if (final && !ok) {
      queue.locked = false;
      setSubmitting(false);
    }
    setSaving(ok && queue.pending.size > 0);
    return ok;
  }

  const sync = useEffectEvent(() => {
    if (queueRef.current.pending.size) flush();
  });

  useEffect(() => {
    const queue = queueRef.current;
    mounted.current = true;
    function warn(event) {
      if (queue.pending.size || queue.request) {
        event.preventDefault();
        event.returnValue = "";
      }
    }
    window.addEventListener("beforeunload", warn);
    window.addEventListener("online", sync);
    document.addEventListener("visibilitychange", sync);
    return () => {
      mounted.current = false;
      window.removeEventListener("beforeunload", warn);
      window.removeEventListener("online", sync);
      document.removeEventListener("visibilitychange", sync);
      sync();
    };
  }, []);

  return { drafts, change, saving, saved, submitting, closed, error, submitError, conflict, flush };
}
