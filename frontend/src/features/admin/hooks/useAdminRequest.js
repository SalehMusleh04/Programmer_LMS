import { useEffect, useState } from "react";

const pending = { data: null, error: null, loading: true };

// Loader must be stable (module-level function or useCallback). Cancel obsolete GETs.
export default function useAdminRequest(loader, enabled = true) {
    const [result, setResult] = useState(null);

    useEffect(() => {
        if (!enabled) return;
        const controller = new AbortController();
        loader(controller.signal).then(
            (data) => {
                if (!controller.signal.aborted) setResult({ loader, data, error: null, loading: false });
            },
            (error) => {
                if (!controller.signal.aborted) setResult({ loader, data: null, error, loading: false });
            },
        );
        return () => controller.abort();
    }, [loader, enabled]);

    if (!enabled) return { data: null, error: null, loading: false };
    return result?.loader === loader ? result : pending;
}
