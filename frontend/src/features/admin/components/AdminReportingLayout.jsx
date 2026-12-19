import { useEffect, useRef, useState } from "react";
import { createPortal } from "react-dom";
import { Toaster } from "sonner";
import useAdminPortal from "../hooks/useAdminPortal";
import useAdminTheme from "../hooks/useAdminTheme";
import AdminDataState from "./ui/AdminDataState";
import AdminDataTable from "./ui/AdminDataTable";
import AdminPagination from "./ui/AdminPagination";
import AdminSelect from "./ui/AdminSelect";
import AdminDatePicker from "./ui/AdminDatePicker";
import { UserAvatar } from "./users/UserIdentity";
import "../styles/admin-users.css";
import "../styles/admin-reporting.css";

export default function AdminReportingLayout({ main, side }) {
    const portal = useAdminPortal();
    const { theme } = useAdminTheme();
    const aside = useRef(null);
    const [fits, setFits] = useState(false);

    useEffect(() => {
        const update = () => setFits(aside.current?.offsetHeight + 112 < window.innerHeight);
        const observer = new ResizeObserver(update);
        observer.observe(aside.current);
        window.addEventListener("resize", update);
        update();
        return () => { observer.disconnect(); window.removeEventListener("resize", update); };
    }, []);

    return <>
        <div className="athar-report-grid">
            <div className="athar-report-main">{main}</div>
            <aside className="athar-report-side" ref={aside} data-sticky={fits}>{side}</aside>
        </div>
        {portal && createPortal(<Toaster theme={theme} richColors position="bottom-right" closeButton />, portal)}
    </>;
}

export function ReportTable({ state, label, columns, selectedId, onOpen, emptyMessage, resetTable, className = "", children }) {
    const data = state.list.data?.data ?? [];
    return <section className={`athar-panel athar-users-table-panel ${className}`} aria-label={label}>
        {children}
        <AdminDataState loading={state.list.loading || state.searchPending} error={state.list.error}
            empty={!state.invalidDate && data.length === 0} message={emptyMessage}
            retry={state.retry} onReset={resetTable} loadingLabel={`Loading ${label.toLowerCase()}`} />
        {data.length > 0 && <AdminDataTable data={data} caption={label} columns={columns} selectedId={selectedId} onOpen={onOpen} />}
        {state.list.data && <AdminPagination meta={state.list.data.meta} label={label}
            onPage={(page) => state.update("page", page)} onPageSize={(size) => state.update("per_page", size)} />}
    </section>;
}

export function ReportingScope({ state, children }) {
    const error = state.invalidDate ? "athar-reporting-date-error" : undefined;
    return <section className="athar-panel athar-report-scope" aria-label="Reporting filters">
        <div className="athar-report-actions">
            {children}
            <div className="athar-filter-field"><span>From (UTC)</span>
                <AdminDatePicker label="From (UTC)" value={state.filters.from} invalid={!!error} describedBy={error}
                    onChange={(value) => state.update("from", value)} />
            </div>
            <div className="athar-filter-field"><span>To (UTC)</span>
                <AdminDatePicker label="To (UTC)" value={state.filters.to} invalid={!!error} describedBy={error}
                    onChange={(value) => state.update("to", value)} />
            </div>
        </div>
        {error && <p id={error} role="alert" className="athar-error-text">{state.invalidDate}</p>}
    </section>;
}

export function ReportSelect({ label, ...props }) {
    return <div className="athar-filter-field"><span>{label}</span><AdminSelect label={label} {...props} /></div>;
}

export function ReportStudent({ student }) {
    return <span className="athar-report-student">
        <UserAvatar user={{ ...student, avatar: student?.avatar_url }} />
        <span><strong>{student?.name ?? "Unknown student"}</strong><small>{student?.email}</small></span>
    </span>;
}

export function ReportCard({ title, actions, className = "", children }) {
    return <section className={`athar-panel athar-report-card ${className}`}>
        <header><h2>{title}</h2>{actions}</header>{children}
    </section>;
}
