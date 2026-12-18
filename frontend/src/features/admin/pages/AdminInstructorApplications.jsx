import { useRef } from "react";
import { createPortal } from "react-dom";
import { motion, useReducedMotion } from "motion/react";
import { CheckCircle2, ClipboardList, Clock, Download, XCircle } from "lucide-react";
import { Toaster } from "sonner";
import useAdminPortal from "../hooks/useAdminPortal";
import useAdminTheme from "../hooks/useAdminTheme";
import useInstructorApplications from "../hooks/useInstructorApplications";
import AdminKpiCards from "../components/ui/AdminKpiCards";
import AdminSelect from "../components/ui/AdminSelect";
import { Button } from "../components/ui/Button";
import { Spinner } from "../components/ui/Spinner";
import UsersFilters from "../components/users/UsersFilters";
import ApplicationsTable from "../components/applications/ApplicationsTable";
import ApplicationDetailsSheet from "../components/applications/ApplicationDetailsSheet";
import { APPLICATION_STATUSES } from "../utils/instructorApplications";
import "../styles/admin-users.css";
import "../styles/admin-applications.css";

const cards = [
    { key: "total", label: "Total Applications", icon: ClipboardList, filter: "" },
    { key: "pending", label: "Pending Applications", icon: Clock, filter: "pending" },
    { key: "approved", label: "Approved Applications", icon: CheckCircle2, filter: "approved" },
    { key: "rejected", label: "Rejected Applications", icon: XCircle, filter: "rejected" },
];

function SpecializationFilter({ request, value, onChange, retry }) {
    const options = [
        ["", request.loading ? "Loading specializations..." : "All specializations"],
        ...(request.data ?? []).map((name) => [`specialization:${name}`, name]),
    ];
    return <div className="athar-filter-field athar-status-field">
        <span>Specialization</span>
        {request.error
            ? <Button variant="outline" onClick={retry}>Retry specializations</Button>
            : <AdminSelect label="Specialization" value={value ? `specialization:${value}` : ""}
                options={options} disabled={request.loading}
                onChange={(key) => onChange(key.slice("specialization:".length))} />}
    </div>;
}

export default function AdminInstructorApplications() {
    const state = useInstructorApplications();
    const heading = useRef(null);
    const portal = useAdminPortal();
    const { theme } = useAdminTheme();
    const reduced = useReducedMotion();
    const initial = reduced ? false : { opacity: 0, y: 8 };
    const animate = { opacity: 1, y: 0 };

    return <div className="athar-users-page athar-applications-page">
        <motion.header className="athar-panel athar-users-header" initial={initial} animate={animate} transition={{ duration: reduced ? 0 : .4 }}>
            <div><h1 ref={heading} tabIndex={-1}>Instructor Applications</h1><p>Review instructor applications and their submission history.</p></div>
            <Button className="athar-export-button" disabled={state.exportDisabled} onClick={state.exportResults}>
                {state.exporting ? <Spinner /> : <Download size={18} />} {state.exporting ? "Exporting..." : "Export Applications"}
            </Button>
        </motion.header>
        <AdminKpiCards request={state.statistics} retry={state.retryStatistics} cards={cards}
            sectionLabel="Platform-wide instructor application statistics" trend="submissions" trendLabel="Submissions"
            population="applications" status={state.filters.status} onSelect={(status) => state.updateFilter("status", status)}
            radialTooltip />
        <motion.section className="athar-panel athar-users-table-panel" aria-label="Instructor applications listing"
            initial={initial} animate={animate} transition={{ duration: reduced ? 0 : .25 }}>
            <UsersFilters tabOptions={APPLICATION_STATUSES} tabField="status" showStatusSelect={false} filters={state.filters}
                searchLabel="Search applicants by name or email" searchPlaceholder="Search applicants..."
                dateFrom="submitted_from" dateTo="submitted_to"
                update={state.updateFilter} reset={state.resetFilters} invalidDate={state.invalidDate}>
                <SpecializationFilter request={state.specializations} value={state.filters.specialization}
                    onChange={(value) => state.updateFilter("specialization", value)} retry={state.retrySpecializations} />
            </UsersFilters>
            <ApplicationsTable state={state} />
        </motion.section>
        <ApplicationDetailsSheet state={state} heading={heading} />
        {portal && createPortal(<Toaster theme={theme} richColors position="bottom-right" closeButton />, portal)}
    </div>;
}
