import { useCallback, useMemo, useState } from "react";
import { useNavigate, useParams, useSearchParams } from "react-router-dom";
import { EyeOff, MessageSquare, Star } from "lucide-react";
import AdminPageHeader from "../components/ui/AdminPageHeader";
import AdminKpiCards from "../components/ui/AdminKpiCards";
import AdminRowActions from "../components/ui/AdminRowActions";
import AdminStatusBadge from "../components/ui/AdminStatusBadge";
import UsersFilters from "../components/users/UsersFilters";
import AdminReportingLayout, { ReportingScope, ReportSelect, ReportStudent, ReportTable } from "../components/AdminReportingLayout";
import { RatingDistribution, ReviewUsage } from "../components/moderation/ReviewCharts";
import AiModerationOverview from "../components/moderation/AiModerationOverview";
import AiSettingsSheet from "../components/moderation/AiSettingsSheet";
import ReviewDetailsSheet from "../components/moderation/ReviewDetailsSheet";
import GeminiConnectionDialog from "../components/ai/GeminiConnectionDialog";
import useAdminReporting from "../hooks/useAdminReporting";
import useAdminRequest from "../hooks/useAdminRequest";
import { listReviews, reviewDetails, reviewStats } from "../services/reviewModerationApi";
import { getConnection, getModeration, getUsage } from "../services/adminAiApi";
import { formatDate, titleCase } from "../utils/userManagement";

const initial = { search: "", target: "", rating: "", visibility: "", status: "", queue: "", from: "", to: "", sort: "newest", page: 1, per_page: 15 };
const tabs = [["", "All Reviews"], ["course", "Course Reviews"], ["instructor", "Instructor Reviews"]];
const statuses = [["", "All AI statuses"], ...["pending", "analyzing", "clear", "flagged", "failed"].map((value) => [value, titleCase(value)])];

export default function AdminReviews() {
    const { id } = useParams();
    const navigate = useNavigate();
    const [params] = useSearchParams();
    const kickoff = { ...initial, queue: params.get("queue") === "hidden_human" ? "hidden_human" : "", visibility: params.get("visibility") === "hidden" ? "hidden" : "", status: params.get("status") === "failed" ? "failed" : "" };
    const state = useAdminReporting({ initial: kickoff, scopeKeys: ["from", "to", "target"], list: listReviews, details: reviewDetails, statistics: reviewStats, id });
    const [range, setRange] = useState("7");
    const [settingsOpen, setSettingsOpen] = useState(false);
    const [connectionTrigger, setConnectionTrigger] = useState(null);
    const [refresh, setRefresh] = useState(0);
    const [connectionRevision, refreshConnection] = useState(0);
    const [usageRevision, setUsageRevision] = useState(0);
    const [savedSettings, setSavedSettings] = useState(null);
    // Changing loader identity invalidates useAdminRequest after mutations.
    // eslint-disable-next-line react-hooks/exhaustive-deps
    const settingsLoader = useCallback((signal) => getModeration(signal), [refresh]);
    // eslint-disable-next-line react-hooks/exhaustive-deps
    const connectionLoader = useCallback((signal) => getConnection(signal), [refresh, connectionRevision]);
    // eslint-disable-next-line react-hooks/exhaustive-deps
    const usageLoader = useCallback((signal) => getUsage(range, signal), [range, refresh, usageRevision]);
    const settingsRequest = useAdminRequest(settingsLoader);
    const settings = savedSettings ? { ...settingsRequest, data: savedSettings } : settingsRequest;
    const connection = useAdminRequest(connectionLoader);
    const usage = useAdminRequest(usageLoader);
    const retryAi = () => { setSavedSettings(null); setRefresh((value) => value + 1); };
    const refreshAll = () => { state.retry(); retryAi(); };
    const open = useCallback((reviewId) => navigate(`/admin/reviews/${reviewId}`), [navigate]);
    const trigger = (text) => [...document.querySelectorAll(".athar-report-side button")].find((button) => button.textContent.trim() === text);
    const openConnection = (event) => setConnectionTrigger(event.currentTarget);
    const openQueue = (queue) => state.apply({ queue, search: "", rating: "", visibility: "", status: "" });
    const tableFiltered = !!(state.filters.search || state.filters.rating || state.filters.visibility || state.filters.status || state.filters.queue);
    const resetTable = () => state.apply({ search: "", rating: "", visibility: "", status: "", queue: "", sort: "newest" });
    const emptyMessage = tableFiltered ? "No matching reviews" : state.filters.target || state.filters.from || state.filters.to
        ? "No reviews in this reporting scope" : "No reviews have been submitted";

    const columns = useMemo(() => [
        { accessorKey: "id", header: "Review ID", cell: ({ row }) => `#${row.original.id}` },
        { id: "student", header: "Student", cell: ({ row }) => <ReportStudent student={row.original.student} /> },
        { id: "target", header: "Review Target", cell: ({ row }) => row.original.target.name ?? "Unavailable" },
        { id: "type", header: "Target Type", cell: ({ row }) => titleCase(row.original.target.type) },
        { accessorKey: "rating", header: "Rating", cell: ({ row }) => `${row.original.rating} / 5` },
        { accessorKey: "comment", header: "Comment", cell: ({ row }) => <span className="athar-review-preview" dir="auto">{row.original.comment || "—"}</span> },
        { id: "visible", header: "Visibility", cell: ({ row }) => <AdminStatusBadge value={row.original.is_hidden ? "hidden" : "visible"} /> },
        { accessorKey: "moderation_status", header: "AI Status", cell: ({ row }) => <AdminStatusBadge value={row.original.moderation_status} /> },
        { accessorKey: "created_at", header: "Date (UTC)", cell: ({ row }) => formatDate(row.original.created_at) },
        { id: "actions", header: "Actions", cell: ({ row }) => <AdminRowActions label={`Actions for review ${row.original.id}`} onOpen={() => open(row.original.id)} /> },
    ], [open]);
    const cards = [
        { key: "total", label: "Total Reviews", icon: MessageSquare, caption: "Visible and hidden reviews", visualization: "none", filter: "" },
        { key: "average", label: "Average Rating", icon: Star, caption: "Visible reviews only", visualization: "none",
            format: (value) => value == null ? "—" : `${value.toFixed(2)} / 5` },
        { key: "hidden", label: "Hidden Reviews", icon: EyeOff, filter: "hidden" },
    ];

    return <div className="athar-users-page">
        <AdminPageHeader title="Reviews" headingId="athar-reviews-heading" description="Monitor course and instructor reviews and manage moderation." />
        <AdminReportingLayout main={<>
            <AdminKpiCards request={state.stats} retry={state.retry} sectionLabel="Review statistics" population="reviews" cards={cards}
                status={state.filters.visibility} onSelect={(value) => state.update("visibility", state.filters.visibility === value ? "" : value)} />
            <ReportingScope state={state}>
                <div className="athar-role-tabs" role="group" aria-label="Review target">
                    {tabs.map(([value, label]) => <button key={value} type="button" aria-pressed={state.filters.target === value}
                        onClick={() => state.update("target", value)}>{label}</button>)}
                </div>
            </ReportingScope>
            <RatingDistribution state={state} />
            <ReportTable state={state} label="Reviews" className="athar-reviews-table" columns={columns} selectedId={id} onOpen={open}
                emptyMessage={emptyMessage} resetTable={tableFiltered ? resetTable : undefined}>
                <UsersFilters filters={state.filters} update={state.update} reset={resetTable}
                    heading={<h2 className="athar-report-table-title">Reviews management</h2>}
                    showRoles={false} showStatusSelect={false} showDates={false}
                    searchLabel="Search reviews" searchPlaceholder="Search reviews...">
                    <ReportSelect label="Rating" value={state.filters.rating} options={[["", "All ratings"], ...[5, 4, 3, 2, 1].map((value) => [String(value), `${value} / 5`])]}
                        onChange={(value) => state.update("rating", value)} />
                    <ReportSelect label="Visibility" value={state.filters.visibility} options={[["", "All reviews"], ["visible", "Visible"], ["hidden", "Hidden"]]}
                        onChange={(value) => state.update("visibility", value)} />
                    <ReportSelect label="AI status" value={state.filters.status} options={statuses} onChange={(value) => state.update("status", value)} />
                    <ReportSelect label="Queue" value={state.filters.queue} options={[["", "All queues"], ["awaiting", "Awaiting analysis"], ["human", "Needs human review"], ["hidden_human", "AI-hidden reviews needing human review"]]}
                        onChange={(value) => openQueue(value)} />
                    <ReportSelect label="Sort" value={state.filters.sort} options={[["newest", "Newest first"], ["oldest", "Oldest first"], ["highest", "Highest rating"], ["lowest", "Lowest rating"]]}
                        onChange={(value) => state.update("sort", value)} />
                </UsersFilters>
            </ReportTable>
        </>} side={<>
            <AiModerationOverview settings={settings} connection={connection} stats={state.stats} retry={refreshAll} openQueue={openQueue}
                openFailed={() => state.apply({ queue: "", search: "", rating: "", visibility: "", status: "failed" })}
                openSettings={() => setSettingsOpen(true)} openConnection={openConnection} />
            <ReviewUsage request={usage} retry={retryAi} range={range} setRange={setRange} />
        </>} />
        <ReviewDetailsSheet id={id} state={state} aiEnabled={settings.data?.enabled && settings.data.verified_model === settings.data.model}
            onMutation={refreshAll} onClose={() => navigate("/admin/reviews", { replace: true })} />
        <AiSettingsSheet open={settingsOpen} onClose={() => setSettingsOpen(false)} settings={settings}
            connection={connection} connectionRevision={connectionRevision} retry={retryAi}
            openConnection={openConnection} returnFocus={() => trigger("AI Settings")}
            onSaved={(next) => setSavedSettings({ ...settings.data, ...next })}
            onTested={(result, model) => {
                if (result.verified) setSavedSettings({ ...settings.data, verified_model: model });
                setUsageRevision((value) => value + 1);
            }} />
        {connectionTrigger && <GeminiConnectionDialog onClose={() => setConnectionTrigger(null)} connection={connection.data}
            returnFocus={() => connectionTrigger.isConnected ? connectionTrigger : document.querySelector("#athar-manage-gemini")}
            onChanged={(action) => {
                if (action === "save" && settings.data) setSavedSettings({ ...settings.data, verified_model: null });
                refreshConnection((value) => value + 1);
            }} />}
    </div>;
}
