import { useEffect, useRef } from "react";
export default function useCourseAutosave({ enabled, values, save, onSaving, onSaved, onFailed }) {
  const first = useRef(true), version = useRef(0);
  useEffect(() => { if (!enabled) return; if (first.current) { first.current = false; return; } const current = ++version.current; const timer = setTimeout(async () => { onSaving(); try { await save(values); if (current === version.current) onSaved(); } catch (error) { if (current === version.current) onFailed(error); } }, 1800); return () => clearTimeout(timer); }, [enabled, JSON.stringify(values)]);
}
