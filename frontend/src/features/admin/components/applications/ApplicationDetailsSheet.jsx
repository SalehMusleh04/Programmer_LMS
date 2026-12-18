import { useRef, useState } from "react";
import { Dialog } from "radix-ui";
import { Briefcase, Clock, FileText, ShieldCheck, UserRound, X } from "lucide-react";
import useAdminPortal from "../../hooks/useAdminPortal";
import { formatDate } from "../../utils/userManagement";
import { professionalUrl } from "../../utils/instructorApplications";
import { UserAvatar, UserBadge } from "../users/UserIdentity";
import AdminConfirmDialog from "../ui/AdminConfirmDialog";
import AdminDataState from "../ui/AdminDataState";
import AdminPagination from "../ui/AdminPagination";
import { Button } from "../ui/Button";
import ApplicationCvDialog from "./ApplicationCvDialog";

function Section({ icon: Icon, title, children }) {
    return <section className="athar-sheet-section">
        <h3><span className="athar-section-icon"><Icon size={20} aria-hidden="true" /></span>{title}</h3>
        {children}
    </section>;
}

function Fact({ label, children }) {
    return <div className="athar-fact"><div><small>{label}</small><strong>{children ?? "Not provided"}</strong></div></div>;
}

function ReviewFacts({ application }) {
    return <dl className="athar-review-facts">
        <dt>Reviewed (UTC)</dt><dd>{formatDate(application.reviewed_at)}</dd>
        <dt>Reviewed by</dt><dd>{application.reviewer?.name ?? (application.reviewed_by ? `#${application.reviewed_by}` : "—")}</dd>
        <dt>{application.status === "rejected" ? "Rejection reason" : "Admin note"}</dt><dd>{application.admin_note || "—"}</dd>
    </dl>;
}

function ApplicationHistory({ application, history, onPage }) {
    // The API paginates previous submissions separately from the selected one.
    const entries = [application, ...(history?.data ?? [])].sort((a, b) =>
        Date.parse(b.created_at) - Date.parse(a.created_at) || b.id - a.id);
    const from = history?.total ? (history.current_page - 1) * history.per_page + 1 : 0;
    return <>
        <ol className="athar-application-timeline">
            {entries.map((entry) => <li key={entry.id} aria-current={entry.id === application.id ? "true" : undefined}>
                <div className="athar-badge-row"><strong>{entry.id === application.id ? "Current application" : `Application #${entry.id}`}</strong>
                    <UserBadge value={entry.status} /></div>
                <p>Submitted (UTC) · {formatDate(entry.created_at)}</p>
                <ReviewFacts application={entry} />
            </li>)}
        </ol>
        {history?.total === 0 && <AdminDataState empty message="No previous applications" />}
        {history?.last_page > 1 && <AdminPagination label="Previous applications" onPage={onPage}
            meta={{ ...history, from, to: from + history.data.length - 1 }} />}
    </>;
}

function ProfessionalLink({ value, label }) {
    const url = professionalUrl(value);
    return url ? <a href={url} target="_blank" rel="noopener noreferrer">{label}</a> : <span>{label} unavailable</span>;
}

export default function ApplicationDetailsSheet({ state, heading }) {
    const container = useAdminPortal();
    const [preview, setPreview] = useState(false);
    const previewTrigger = useRef(null);
    const sheetTitle = useRef(null);
    const approveTrigger = useRef(null);
    const rejectTrigger = useRef(null);
    const reviewTrigger = useRef(null);
    const { application, details, confirmation, busy, reason, reasonError } = state;
    const user = application?.user;
    const rejecting = confirmation?.action === "reject";

    if (!container) return null;
    function close() {
        if (busy) return;
        setPreview(false);
        state.openApplication(null);
    }

    return <Dialog.Root open={state.id !== null} onOpenChange={(open) => { if (!open) close(); }}>
        <Dialog.Portal container={container}>
            <Dialog.Overlay className="athar-overlay" />
            <Dialog.Content className="athar-sheet athar-application-sheet" onCloseAutoFocus={(event) => {
                event.preventDefault();
                heading.current?.focus();
            }} onEscapeKeyDown={(event) => { if (busy) event.preventDefault(); }}
                onPointerDownOutside={(event) => { if (busy) event.preventDefault(); }}>
                <header className="athar-sheet-header">
                    <Dialog.Title ref={sheetTitle} tabIndex={-1}>Application Details</Dialog.Title>
                    <Dialog.Description className="admin-visually-hidden">View the instructor application and review history.</Dialog.Description>
                    <Dialog.Close asChild><button type="button" className="athar-icon-button" aria-label="Close application details" disabled={busy}><X size={22} /></button></Dialog.Close>
                </header>
                <div className="athar-sheet-body">
                    <AdminDataState loading={details.loading} loadingLabel="Loading application details" error={details.error} retry={state.retryDetails} />
                    {application && <>
                        <Section icon={UserRound} title="Applicant Information">
                            <div className="athar-user-profile">
                                <UserAvatar user={{ ...user, avatar: user?.avatar_url }} large />
                                <div><h3>{user?.name || "Applicant unavailable"}</h3><p>{user?.email}</p></div>
                            </div>
                            <Fact label="Phone number">{user?.phone}</Fact>
                        </Section>
                        <Section icon={Briefcase} title="Professional Information">
                            <div className="athar-fact-grid">
                                <Fact label="Specialization">{application.specialization}</Fact>
                                <Fact label="Years of experience">{application.experience_years}</Fact>
                            </div>
                        </Section>
                        <Section icon={FileText} title="CV & Professional Links">
                            <div className="athar-application-links">
                                <ProfessionalLink label="Portfolio" value={application.portfolio_url} />
                                <ProfessionalLink label="GitHub" value={application.github_url} />
                                {application.has_cv ? <Button ref={previewTrigger} variant="outline" onClick={() => setPreview(true)}>Preview CV</Button>
                                    : <span>CV unavailable</span>}
                            </div>
                        </Section>
                        <Section icon={Clock} title="Application History">
                            <ApplicationHistory application={application} history={state.history} onPage={state.setHistoryPage} />
                        </Section>
                        <Section icon={ShieldCheck} title="Review Information">
                            <div className="athar-badge-row"><UserBadge value={application.status} />
                                <span>Submitted (UTC) · {formatDate(application.created_at)}</span></div>
                            <ReviewFacts application={application} />
                        </Section>
                    </>}
                </div>
                {state.eligible && <footer className="athar-sheet-footer athar-application-actions">
                    <Button ref={rejectTrigger} variant="destructive" onClick={() => { reviewTrigger.current = rejectTrigger.current; state.requestReview("reject"); }}>Reject</Button>
                    <Button ref={approveTrigger} onClick={() => { reviewTrigger.current = approveTrigger.current; state.requestReview("approve"); }}>Approve</Button>
                </footer>}
                <ApplicationCvDialog id={state.id} open={preview} onClose={() => setPreview(false)} trigger={previewTrigger} />
                <AdminConfirmDialog confirmation={confirmation} busy={busy} onClose={state.closeConfirmation} onConfirm={state.confirmReview}
                    options={{
                        title: rejecting ? "Reject application?" : "Approve application?",
                        label: rejecting ? "Reject application" : "Approve application",
                        description: rejecting ? "Record the reason for rejecting this application." : "Approve this instructor application.",
                        danger: rejecting,
                        focus: () => reviewTrigger.current?.isConnected ? reviewTrigger.current : sheetTitle.current,
                    }}>
                    {rejecting && <label className="athar-rejection-field">
                        <span>Rejection reason (required)</span>
                        <textarea rows={4} value={reason} disabled={busy} required aria-invalid={!!reasonError}
                            aria-describedby={reasonError ? "athar-rejection-error" : undefined}
                            onChange={(event) => state.changeReason(event.target.value)} />
                        {reasonError && <span id="athar-rejection-error" className="athar-error-text" role="alert">{reasonError}</span>}
                    </label>}
                </AdminConfirmDialog>
            </Dialog.Content>
        </Dialog.Portal>
    </Dialog.Root>;
}
