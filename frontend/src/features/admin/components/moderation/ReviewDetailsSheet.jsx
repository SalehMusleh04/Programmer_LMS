import { useState } from "react";
import { Bot, CalendarDays, ShieldCheck, Star, Text } from "lucide-react";
import { toast } from "sonner";
import AdminConfirmDialog from "../ui/AdminConfirmDialog";
import AdminDetailsSheet, { AdminFact } from "../ui/AdminDetailsSheet";
import AdminDataState from "../ui/AdminDataState";
import AdminStatusBadge from "../ui/AdminStatusBadge";
import { Button } from "../ui/Button";
import { Input } from "../ui/Input";
import { Label } from "../ui/Label";
import { ReportStudent } from "../AdminReportingLayout";
import { analyzeReview, updateVisibility } from "../../services/reviewModerationApi";
import { errorMessage, formatDate } from "../../utils/userManagement";
import { adminAiErrorMessage, moderationLabel } from "../../utils/reporting";

const utcTime = new Intl.DateTimeFormat("en-GB", { dateStyle: "medium", timeStyle: "short", timeZone: "UTC" });
const formatUtc = (value) => value && Number.isFinite(Date.parse(value)) ? `${utcTime.format(new Date(value))} UTC` : null;
const visibility = (hidden) => hidden ? "hidden" : "visible";
const errorCategories = new Set(["invalid_response", "inconsistent_decision", "connection_required", "connection_rejected",
    "model_unavailable", "quota_limited", "quota_cooldown", "transport_error", "provider_error", "request_error",
    "service_unavailable", "settings_changed", "attempt_expired"]);

function DecisionHistory({ events }) {
    if (!events.length) return <p>No moderation decisions recorded.</p>;
    return <ol className="athar-review-history">
        {[...events].reverse().map((event) => {
            const human = event.source === "admin";
            const actor = human ? (event.admin_id ? `Admin #${event.admin_id}` : "Admin") : event.source === "ai" ? "AI" : null;
            const Icon = human ? ShieldCheck : event.source === "ai" ? Bot : Text;
            const time = formatUtc(event.at);
            return <li key={event.id}>
                <span className="athar-section-icon"><Icon size={16} aria-hidden="true" /></span>
                <div>
                    <strong>{[moderationLabel(event.action), actor].filter(Boolean).join(" · ")}</strong>
                    {event.analysis_operation && event.analysis_operation !== event.action &&
                        <small>{moderationLabel(event.analysis_operation)}</small>}
                    {event.reason && <p dir="auto">{human ? event.reason : moderationLabel(event.reason)}</p>}
                    {typeof event.previous_hidden === "boolean" && typeof event.is_hidden === "boolean" &&
                        <div className="athar-report-actions" aria-label="Previous and resulting visibility">
                            <AdminStatusBadge value={visibility(event.previous_hidden)} />
                            <span aria-hidden="true">→</span><AdminStatusBadge value={visibility(event.is_hidden)} />
                        </div>}
                    {time && <time dateTime={event.at}>{time}</time>}
                </div>
            </li>;
        })}
    </ol>;
}

export default function ReviewDetailsSheet({ id, state, aiEnabled, onClose, onMutation }) {
    const review = state.detail.data;
    const [busy, setBusy] = useState(false);
    const [confirmation, setConfirmation] = useState(null);
    const [reason, setReason] = useState("");
    const [error, setError] = useState("");
    const actions = { pending: "Analyze", failed: "Retry", clear: "Recheck", flagged: "Recheck" };
    const analysisAction = actions[review?.moderation_status];
    const analysis = review?.analysis;
    const errorCategory = errorCategories.has(analysis?.error) ? analysis.error : null;
    const analysisTime = formatUtc(analysis?.finished_at ?? analysis?.queued_at);

    function confirm(isHidden, override = false) {
        setError("");
        setReason("");
        setConfirmation({ isHidden, override });
    }

    async function mutate(action, message, onSuccess) {
        setBusy(true);
        setError("");
        try {
            await action();
            onSuccess?.();
            toast.success(message);
            onMutation();
        } catch (problem) {
            const message = errorMessage(problem);
            setError(message);
            toast.error(message);
        } finally { setBusy(false); }
    }

    const footer = review && <div className="athar-report-actions athar-review-footer">
        <Button variant="outline" disabled={busy} onClick={() => confirm(!review.is_hidden, true)}>Admin Override</Button>
        {analysisAction && <Button variant="outline" disabled={busy || !aiEnabled}
            onClick={() => mutate(() => analyzeReview(id, analysisAction.toLowerCase()), "Analysis queued.")}>{analysisAction}</Button>}
        {review.moderation_status === "analyzing" && <Button variant="outline" onClick={onMutation}>Refresh status</Button>}
        <Button className="athar-sheet-action" variant={review.is_hidden ? "default" : "destructive"}
            disabled={busy} onClick={() => confirm(!review.is_hidden)}>{review.is_hidden ? "Restore" : "Hide"}</Button>
    </div>;

    return <AdminDetailsSheet open={!!id} onClose={onClose} busy={busy} title="Review Details" className="athar-review-sheet"
        description="Read the review and manage moderation decisions." footer={footer}
        returnFocus={() => document.querySelector("#athar-reviews-heading")}
        overlayChildren={<AdminConfirmDialog confirmation={confirmation} busy={busy}
            onClose={() => { if (!busy) setConfirmation(null); }}
            onConfirm={() => {
                if (!reason.trim()) { setError("Enter the reason for this decision."); return; }
                mutate(() => updateVisibility(id, { is_hidden: confirmation.isHidden, reason, override: confirmation.override }),
                    "Review decision saved.", () => setConfirmation(null));
            }}
            options={{ danger: confirmation?.isHidden, title: confirmation?.override ? "Record an Admin override?" : confirmation?.isHidden ? "Hide this review?" : "Restore this review?",
                description: confirmation?.isHidden ? "The review will be hidden from public listings and ratings." : "The review will be included in public listings and ratings.",
                label: "Save decision" }}>
            <Label htmlFor="athar-review-reason">Reason</Label>
            <Input id="athar-review-reason" value={reason} maxLength={600} onChange={(event) => setReason(event.target.value)} />
            {error && <p role="alert">{error}</p>}
        </AdminConfirmDialog>}>
        {!state.validId ? <AdminDataState empty message="Invalid review ID" /> :
            <AdminDataState {...state.detail} retry={state.retry} loadingLabel="Loading review details" />}
        {review && <>
            <div className="athar-user-profile"><ReportStudent student={review.student} /></div>
            <section className="athar-sheet-section">
                <h3><span className="athar-section-icon"><Text size={20} /></span>Review #{review.id}</h3>
                <div className="athar-fact-grid">
                    <AdminFact icon={Text} label={review.target.type === "course" ? "Course" : "Instructor"} value={review.target.name} />
                    <AdminFact icon={Star} label="Rating" value={`${review.rating} / 5`} />
                    <AdminFact icon={CalendarDays} label="Created (UTC)" value={formatDate(review.created_at)} />
                    <AdminFact icon={CalendarDays} label="Last updated (UTC)" value={formatDate(review.updated_at)} />
                </div>
                <p dir="auto" className="athar-about athar-report-description athar-review-comment">{review.comment || "No written comment."}</p>
                <div className="athar-report-actions"><span>Visibility</span><AdminStatusBadge value={visibility(review.is_hidden)} /></div>
            </section>
            <section className="athar-sheet-section">
                <h3><span className="athar-section-icon"><Bot size={20} /></span>AI Moderation</h3>
                <div className="athar-report-actions"><span>AI status</span><AdminStatusBadge value={review.moderation_status} /></div>
                {analysis && <div className="athar-about athar-report-description athar-review-analysis">
                    {analysis.error ? <>
                        <strong>{errorCategory ? moderationLabel(errorCategory) : "Analysis failed"}</strong>
                        <p>{adminAiErrorMessage({ response: { data: { code: errorCategory } } })}</p>
                        {errorCategory && <small>Error category: <code>{errorCategory}</code></small>}
                    </> : analysis.classification && <>
                        <strong>{moderationLabel(analysis.classification)}</strong>
                        {analysis.recommendation && <small>Recommendation · {moderationLabel(analysis.recommendation)}</small>}
                        {analysis.explanation && <p dir="auto"><b>{analysis.explanation_source === "policy" ? "Policy rationale" : "Recorded provider explanation"} · </b>{analysis.explanation}</p>}
                    </>}
                    {(analysis.model || analysisTime) && <small>{[analysis.model, analysisTime].filter(Boolean).join(" · ")}</small>}
                </div>}
                {review.admin_decision && <div className="athar-about athar-review-admin-decision">
                    <strong>Current Admin decision</strong>
                    <p>This decision takes precedence over AI recommendations.</p>
                    <p dir="auto">{review.admin_decision.reason}</p>
                </div>}
            </section>
            <section className="athar-sheet-section">
                <h3>Decision History</h3>
                <DecisionHistory events={review.history ?? []} />
            </section>
        </>}
    </AdminDetailsSheet>;
}
