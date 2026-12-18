import { useCallback, useEffect, useMemo, useState } from "react";
import { toast } from "sonner";
import useAdminRequest from "./useAdminRequest";
import { listUsers, getUser, getStatistics, changeUserStatus, downloadUsers } from "../services/usersApi";
import { DEFAULT_FILTERS, accountAction, dateRangeError, errorMessage } from "../utils/userManagement";

export default function useUserManagement(id, scope) {
    const [filters, setFilters] = useState(DEFAULT_FILTERS);
    const [debouncedSearch, setDebouncedSearch] = useState("");
    const [revision, setRevision] = useState(0);
    const [confirmation, setConfirmation] = useState(null);
    const [busy, setBusy] = useState(false);
    const [exporting, setExporting] = useState(false);
    const [detailPagination, setDetailPagination] = useState(null);
    const detailPages = detailPagination?.id === id ? detailPagination?.pages : undefined;
    const invalidDate = dateRangeError(filters);

    useEffect(() => {
        const timeout = setTimeout(() => setDebouncedSearch(filters.search), 300);
        return () => clearTimeout(timeout);
    }, [filters.search]);

    // Avoid querying a half-entered search term or invalid date range.
    const searchPending = filters.search !== debouncedSearch;
    const applied = useMemo(() => ({ ...filters, search: debouncedSearch }), [filters, debouncedSearch]);
    const loadList = useCallback((signal) => { void revision; return listUsers(applied, signal, scope); }, [applied, revision, scope]);
    const loadStats = useCallback((signal) => { void revision; return getStatistics(signal, scope); }, [revision, scope]);
    const loadDetails = useCallback((signal) => { void revision; return getUser(id, signal, scope, detailPages); }, [id, revision, scope, detailPages]);
    const validId = /^\d+$/.test(id || "");
    const list = useAdminRequest(loadList, !invalidDate && !searchPending);
    const statistics = useAdminRequest(loadStats);
    const details = useAdminRequest(loadDetails, validId);
    const reload = () => setRevision((value) => value + 1);

    function updateFilter(key, value) {
        setFilters((old) => ({ ...old, [key]: value, page: key === "page" ? value : 1 }));
    }

    function resetFilters() {
        setFilters((old) => ({ ...DEFAULT_FILTERS, per_page: old.per_page }));
    }

    function requestAction(user) {
        const action = accountAction(user);
        if (action) setConfirmation({ user, action });
    }

    async function confirmAction() {
        if (!confirmation || busy) return;
        setBusy(true);
        try {
            const { action, user } = confirmation;
            await changeUserStatus(user.id, action, scope);
            toast.success(action === "ban" ? "User banned successfully." : "User unbanned successfully.");
            setConfirmation(null);
            // A changed status can remove the last row on a filtered page.
            setFilters((old) => ({ ...old, page: 1 }));
            reload();
        } catch (error) {
            toast.error(errorMessage(error));
            if ([403, 404, 409].includes(error.response?.status)) {
                setConfirmation(null);
                reload();
            }
        } finally {
            setBusy(false);
        }
    }

    async function exportResults() {
        if (exporting || invalidDate || searchPending || list.loading || list.error || !list.data?.meta?.total) return;
        setExporting(true);
        try {
            await downloadUsers(applied, scope);
            toast.success("CSV download started.");
        } catch (error) {
            toast.error(errorMessage(error));
        } finally {
            setExporting(false);
        }
    }

    return {
        filters, updateFilter, resetFilters, invalidDate, searchPending,
        list, statistics, details, validId, reload,
        confirmation, requestAction, busy, confirmAction,
        dismissConfirmation: () => { if (!busy) setConfirmation(null); },
        exportResults, exporting,
        clearDetailPages: () => setDetailPagination(null),
        updateDetailPage: (section, page) => setDetailPagination({ id, pages: { ...detailPages, [section]: page } }),
    };
}
