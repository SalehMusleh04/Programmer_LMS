import { useCallback, useEffect, useRef, useState } from "react";
import { useSearchParams } from "react-router-dom";
import { useSelector } from "react-redux";
import { toast } from "sonner";
import useAdminRequest from "./useAdminRequest";
import {
    downloadApplications, getApplication, getApplicationSpecializations, getApplicationStatistics,
    listApplications, reviewApplication,
} from "../services/instructorApplicationsApi";
import { APPLICATION_FILTERS, canReview, rejectionError } from "../utils/instructorApplications";
import { dateRangeError, errorMessage } from "../utils/userManagement";

export default function useInstructorApplications() {
    const admin = useSelector((state) => state.auth.user);
    const [params] = useSearchParams();
    const [filters, setFilters] = useState(() => ({ ...APPLICATION_FILTERS, status: params.get('status') === 'pending' ? 'pending' : APPLICATION_FILTERS.status }));
    const [debouncedSearch, setDebouncedSearch] = useState("");
    const [id, setId] = useState(null);
    const [historyPage, setHistoryPage] = useState(1);
    const [listRevision, setListRevision] = useState(0);
    const [detailsRevision, setDetailsRevision] = useState(0);
    const [previousDetails, setPreviousDetails] = useState(null);
    const [confirmation, setConfirmation] = useState(null);
    const [reason, setReason] = useState("");
    const [reasonError, setReasonError] = useState("");
    const [busy, setBusy] = useState(false);
    const [statisticsRevision, setStatisticsRevision] = useState(0);
    const [specializationsRevision, setSpecializationsRevision] = useState(0);
    const [exporting, setExporting] = useState(false);
    const exportingRequest = useRef(false);
    const reviewing = useRef(false);
    const invalidDate = dateRangeError({ registered_from: filters.submitted_from, registered_to: filters.submitted_to });
    const searchPending = filters.search !== debouncedSearch;

    useEffect(() => {
        const timer = setTimeout(() => setDebouncedSearch(filters.search), 300);
        return () => clearTimeout(timer);
    }, [filters.search]);

    const loadList = useCallback(async (signal) => {
        void listRevision;
        const result = await listApplications(filters, signal);
        if (!signal.aborted && filters.page > result.meta.last_page) {
            setFilters((current) => current === filters ? { ...current, page: result.meta.last_page } : current);
        }
        return result;
    }, [filters, listRevision]);
    const loadDetails = useCallback(async (signal) => {
        void detailsRevision;
        const result = await getApplication(id, historyPage, signal);
        if (!signal.aborted) setPreviousDetails(result);
        return result;
    }, [id, historyPage, detailsRevision]);
    const loadStatistics = useCallback((signal) => {
        void statisticsRevision;
        return getApplicationStatistics(signal);
    }, [statisticsRevision]);
    const loadSpecializations = useCallback((signal) => {
        void specializationsRevision;
        return getApplicationSpecializations(signal);
    }, [specializationsRevision]);
    const statistics = useAdminRequest(loadStatistics);
    const specializations = useAdminRequest(loadSpecializations);
    const list = useAdminRequest(loadList, !invalidDate && !searchPending);
    const details = useAdminRequest(loadDetails, id !== null);
    const openApplication = useCallback((nextId) => {
        setId(nextId);
        setHistoryPage(1);
        setPreviousDetails(null);
        setDetailsRevision((value) => value + 1);
    }, []);
    const retryDetails = () => setDetailsRevision((value) => value + 1);
    const retryList = () => setListRevision((value) => value + 1);
    const retryStatistics = () => setStatisticsRevision((value) => value + 1);
    const retrySpecializations = () => setSpecializationsRevision((value) => value + 1);
    const exportDisabled = exporting || searchPending || !!invalidDate
        || list.loading || !!list.error || !list.data?.meta?.total;
    const currentDetails = details.data ?? previousDetails;
    const application = currentDetails?.data;
    const eligible = !details.loading && !details.error && canReview(application, admin);

    function updateFilter(key, value) {
        setFilters((previous) => ({ ...previous, [key]: value, page: key === "page" ? value : 1 }));
    }

    async function exportResults() {
        if (exportDisabled || exportingRequest.current) return;
        exportingRequest.current = true;
        setExporting(true);
        try {
            await downloadApplications(filters);
            toast.success("CSV download started.");
        } catch (error) {
            toast.error(errorMessage(error));
        } finally {
            exportingRequest.current = false;
            setExporting(false);
        }
    }

    function requestReview(action) {
        if (!eligible || reviewing.current) return;
        setReason("");
        setReasonError("");
        setConfirmation({ action, user: application.user });
    }

    async function confirmReview() {
        if (!confirmation || !eligible || reviewing.current) return;
        const { action } = confirmation;
        const validation = action === "reject" ? rejectionError(reason) : "";
        if (validation) {
            setReasonError(validation);
            return;
        }

        reviewing.current = true;
        setBusy(true);
        try {
            const response = await reviewApplication(id, action, reason.trim());
            setPreviousDetails({ ...currentDetails, data: response.data });
            setConfirmation(null);
            toast.success(response.message);
            retryStatistics();
            retryList();
            retryDetails();
        } catch (error) {
            const { status, data } = error.response ?? {};
            const message = data?.errors?.admin_note?.[0];
            if (status === 422 && message) setReasonError(message);
            toast.error(status === 409 ? data?.message || "The application has changed." : message || errorMessage(error));
            if ([403, 404, 409].includes(status)) {
                setConfirmation(null);
                if (status === 409) retryStatistics();
                retryList();
                retryDetails();
            }
        } finally {
            reviewing.current = false;
            setBusy(false);
        }
    }

    return {
        id, openApplication, filters, updateFilter, invalidDate, searchPending, list, retryList,
        statistics, retryStatistics, specializations, retrySpecializations, exporting, exportDisabled, exportResults,
        resetFilters: () => setFilters((previous) => ({ ...APPLICATION_FILTERS, per_page: previous.per_page })),
        application, details, history: currentDetails?.history, retryDetails, setHistoryPage, eligible, requestReview,
        confirmation, busy, reason, reasonError, confirmReview,
        changeReason: (value) => { setReason(value); setReasonError(""); },
        closeConfirmation: () => { if (!reviewing.current) setConfirmation(null); },
    };
}
