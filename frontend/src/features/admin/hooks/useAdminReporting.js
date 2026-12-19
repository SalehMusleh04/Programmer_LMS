import { useCallback, useEffect, useMemo, useState } from "react";
import useAdminRequest from "./useAdminRequest";

const clean = (values) => Object.fromEntries(Object.entries(values).filter(([, value]) => value !== "" && value != null));

export default function useAdminReporting({ initial, scopeKeys, list, statistics, details, id }) {
    const [filters, setFilters] = useState(initial);
    const [query, setQuery] = useState("");
    const [version, setVersion] = useState(0);
    const search = filters.search.trim();

    useEffect(() => {
        const timer = setTimeout(() => setQuery(search), 260);
        return () => clearTimeout(timer);
    }, [search]);

    const invalidDate = filters.from && filters.to && filters.from > filters.to ? "End date must be on or after the start date." : "";
    const params = useMemo(() => clean({ ...filters, search: query }), [filters, query]);
    const scope = JSON.stringify(clean(Object.fromEntries(scopeKeys.map((key) => [key, filters[key]]))));
    const validId = /^\d+$/.test(id ?? "") && Number(id) > 0;

    // Changing loader identity invalidates useAdminRequest after retries and mutations.
    // eslint-disable-next-line react-hooks/exhaustive-deps
    const loadList = useCallback((signal) => list(params, signal), [list, params, version]);
    // eslint-disable-next-line react-hooks/exhaustive-deps
    const loadStats = useCallback((signal) => statistics(JSON.parse(scope), signal), [scope, statistics, version]);
    // eslint-disable-next-line react-hooks/exhaustive-deps
    const loadDetails = useCallback((signal) => details(id, signal), [details, id, version]);

    const listRequest = useAdminRequest(loadList, !invalidDate && query === search);
    const statsRequest = useAdminRequest(loadStats, !invalidDate);
    const detailRequest = useAdminRequest(loadDetails, validId);

    const update = useCallback((key, value) => setFilters((current) => ({
        ...current, [key]: value, page: key === "page" ? value : 1,
        ...(key !== "queue" && !["page", "per_page", "sort"].includes(key) ? { queue: "" } : {}),
    })), []);

    const apply = (next) => setFilters((current) => ({ ...current, ...next, page: 1 }));
    const reset = () => { setQuery(""); setFilters(initial); };
    const retry = () => setVersion((current) => current + 1);

    return { filters, list: listRequest, stats: statsRequest, detail: detailRequest, validId,
        params, invalidDate, searchPending: query !== search, update, apply, reset, retry };
}
