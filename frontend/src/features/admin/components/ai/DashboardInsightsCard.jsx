import { useCallback, useRef, useState } from "react";
import { Link } from "react-router-dom";
import { ArrowUpRight, GraduationCap, Settings2, Sparkles, TrendingUp, TriangleAlert } from "lucide-react";
import { Line, LineChart, ResponsiveContainer, Tooltip } from "recharts";
import useAdminTheme from "../../hooks/useAdminTheme";
import api from "../../../../api/axios";
import { ReportCard, ReportSelect } from "../AdminReportingLayout";
import GeminiConnectionDialog from "../ai/GeminiConnectionDialog";
import AdminDataState from "../ui/AdminDataState";
import AdminDetailsSheet from "../ui/AdminDetailsSheet";
import { Button } from "../ui/Button";
import useAdminRequest from "../../hooks/useAdminRequest";
import { getConnection, getModels } from "../../services/adminAiApi";
import { formatDate } from "../../utils/userManagement";

const endpoint = "/admin/dashboard/insights";
const destinations = {
    dashboard: ["/admin", "Overview"], users: ["/admin/users", "Users"], courses: ["/admin/courses", "Courses"],
    payments: ["/admin/payments", "Payments"], reviews: ["/admin/reviews", "Reviews"],
    learning_report: ["/admin/reports?tab=learning", "Learning Report"], financial_report: ["/admin/reports?tab=financial", "Financial Report"],
    "instructor-applications": ["/admin/instructor-applications", "Instructor Applications"], reports: ["/admin/reports", "Reports"],
};
const errorText = (error) => error.response?.data?.message ?? "Unable to complete the request. Try again.";
const metricLabel = (metric) => metric.replaceAll("_", " ");

function SettingsForm({ settings, scope, onSaved }) {
    const [form, setForm] = useState(settings);
    const [connectionOpen, setConnectionOpen] = useState(false);
    const [modelRevision, setModelRevision] = useState(0);
    const [busy, setBusy] = useState("");
    const [notice, setNotice] = useState("");
    const [error, setError] = useState("");
    const [preview, setPreview] = useState(null);
    const [connectionRevision, setConnectionRevision] = useState(0);
    const connectionButton = useRef(null);
    const loadConnection = useCallback(async (signal) => ({ ...await getConnection(signal), connectionRevision }), [connectionRevision]);
    const loadModels = useCallback(async (signal) => ({ models: await getModels(signal), modelRevision }), [modelRevision]);
    const connection = useAdminRequest(loadConnection);
    const models = useAdminRequest(loadModels, modelRevision > 0);
    const update = (name, value) => setForm((previous) => ({ ...previous, [name]: value }));

    async function action(operation) {
        setBusy(operation);
        setError("");
        setNotice("");
        setPreview(null);
        try {
            const editable = { model: form.model, prompt: form.prompt, instructions: form.instructions };
            if (operation === "test") {
                const { data } = await api.post(endpoint + "/test", { ...scope, ...editable });
                setPreview(data.data);
            } else {
                const { data } = await api.put(endpoint + "/settings",
                    operation === "reset" ? { reset: true } : { ...editable, enabled: form.enabled });
                setForm((previous) => ({ ...previous, ...data.data }));
                onSaved();
                setNotice(operation === "reset" ? "Dashboard insight defaults restored." : "Dashboard insight settings saved.");
            }
        } catch (problem) { setError(errorText(problem)); }
        finally { setBusy(""); }
    }

    const options = [[form.model, form.model], ...(models.data?.models ?? []).filter((model) => model.available && model.id !== form.model)
        .map((model) => [model.id, model.display_name])];

    return <div className="athar-settings-stack">
        <label><input type="checkbox" checked={form.enabled} onChange={(event) => update("enabled", event.target.checked)} /> Enable Dashboard AI Insights</label>
        <ReportCard title="Shared Gemini Connection">
            <p>Changing the Gemini API key affects Dashboard AI Insights and Review Moderation.</p>
            <div className="athar-report-actions">
                <Button ref={connectionButton} variant="outline" onClick={() => setConnectionOpen(true)} disabled={!!busy}>Manage connection</Button>
                <Button variant="outline" onClick={() => setModelRevision((value) => value + 1)} disabled={models.loading || !connection.data?.has_key}>Discover models</Button>
            </div>
            {models.error && <p role="alert">{errorText(models.error)}</p>}
            <ReportSelect label="Model" value={form.model} options={options} onChange={(value) => update("model", value)} />
            {form.verified_model === form.model && <p>Model verified on the saved connection.</p>}
        </ReportCard>
        <label>Analytics prompt<textarea rows={5} maxLength={3000} value={form.prompt} onChange={(event) => update("prompt", event.target.value)} /></label>
        <label>Custom instructions<textarea rows={3} maxLength={2000} value={form.instructions} onChange={(event) => update("instructions", event.target.value)} /></label>
        <p>Use aggregate metrics only. Keep names, contact details and credentials out of prompts.</p>
        <div className="athar-report-actions">
            <Button onClick={() => action("save")} disabled={!!busy || !form.prompt.trim()}>Save settings</Button>
            <Button variant="outline" onClick={() => action("test")} disabled={!!busy || !form.prompt.trim() || !connection.data?.has_key}>Test prompt</Button>
            <Button variant="outline" onClick={() => action("reset")} disabled={!!busy}>Reset defaults</Button>
        </div>
        {busy && <p role="status">Working…</p>}
        {error && <p role="alert">{error}</p>}
        {notice && <p role="status">{notice}</p>}
        {preview && <ReportCard title="Prompt Test Result"><p>{preview.summary}</p></ReportCard>}
        <ReportCard title="Usage · Last 30 days">
            <p>{settings.usage.requests} total · {settings.usage.successful} HTTP successful · {settings.usage.failed} HTTP failed</p>
            {settings.trend.length > 0 && <ul className="athar-dashboard-list">{settings.trend.slice(0, 7).map((point) => <li key={point.id}>
                <time dateTime={point.period}>{formatDate(point.period)}</time> <strong>{point.requests} requests</strong>
            </li>)}</ul>}
        </ReportCard>
        {connectionOpen && <GeminiConnectionDialog connection={connection.data} onClose={() => setConnectionOpen(false)}
            returnFocus={() => connectionButton.current} onChanged={() => { setConnectionRevision((value) => value + 1); setModelRevision(0); onSaved(); }} />}
    </div>;
}

function InsightSignal({ finding, growth, currency }) {
    const { reducedMotion } = useAdminTheme();
    const Icon = finding.category === "learning" ? GraduationCap : finding.category === "risk" ? TriangleAlert : TrendingUp;
    const size = ["completion_rate", "average_quiz_score", "quiz_pass_rate"].includes(finding.metric);
    const series = finding.metric === "new_students" ? "students" : finding.metric === "new_instructors" ? "instructors" : null;
    const amount = finding.metric.includes("revenue")
        ? new Intl.NumberFormat("en", { style: "currency", currency }).format(finding.value)
        : finding.value.toLocaleString() + (size ? "%" : "");

    return <ReportCard title={<><Icon size={16} aria-hidden="true" /> {finding.title}</>} className={"athar-insight-signal athar-insight-" + finding.category}>
        <strong>{amount}</strong><small>{metricLabel(finding.metric)} · {finding.priority} priority</small>
        {size && <progress aria-label={metricLabel(finding.metric)} value={finding.value} max={100} />}
        {series && growth.length > 1 && <div className="athar-insight-sparkline">
            <ResponsiveContainer width="100%" height="100%">
                <LineChart data={growth} accessibilityLayer><Tooltip labelFormatter={(_, data) => data?.[0]?.payload?.date ?? ""} />
                    <Line dataKey={series} dot={false} stroke="var(--athar-report-success)" strokeWidth={2} isAnimationActive={!reducedMotion} />
                </LineChart>
            </ResponsiveContainer>
        </div>}
        <p>{finding.detail}</p>
    </ReportCard>;
}
export default function DashboardInsightsCard({ scope, growth }) {
    const [revision, setRevision] = useState(0);
    const [view, setView] = useState("");
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState("");
    const [fresh, setFresh] = useState(null);
    const detailTrigger = useRef(null);
    const settingsTrigger = useRef(null);
    const load = useCallback(async (signal) => {
        const { data } = await api.get(endpoint, { params: scope, signal });
        return { ...data.data, revision };
    }, [scope, revision]);
    const [settingsRevision, setSettingsRevision] = useState(0);
    const loadSettings = useCallback(async (signal) => ({ ...(await api.get(endpoint + "/settings", { signal })).data.data, settingsRevision }), [settingsRevision]);
    const request = useAdminRequest(load);
    const settings = useAdminRequest(loadSettings, view === "settings");
    const analysis = fresh ?? request.data?.analysis;
    const saved = () => { setFresh(null); setRevision((value) => value + 1); };
    const period = formatDate(scope.from) + " – " + formatDate(scope.to) + " · UTC";

    async function generate() {
        setBusy(true);
        setError("");
        try {
            const { data } = await api.post(endpoint + (analysis ? "/refresh" : "/generate"), scope);
            setFresh(data.data);
        } catch (problem) { setError(errorText(problem)); }
        finally { setBusy(false); }
    }

    const action = <Button onClick={generate} disabled={busy || !request.data?.enabled || !request.data?.has_key}>
        {busy ? "Generating…" : analysis ? "Refresh" : "Generate"}
    </Button>;
    const settingsAction = <Button ref={settingsTrigger} variant="outline" onClick={() => setView("settings")}><Settings2 size={16} /> Settings</Button>;

    return <ReportCard title={<><Sparkles size={19} aria-hidden="true" /> AI Insights</>} className="athar-dashboard-insights" actions={settingsAction}>
        <AdminDataState {...request} retry={saved} loadingLabel="Loading AI Insights" />
        {!request.loading && !request.error && <>
            <small>{period}</small>
            {analysis ? <>
                <p>{analysis.summary}</p>
                <ul>{analysis.findings.slice(0, 2).map((finding, index) => <li key={index}>{finding.title}</li>)}</ul>
                <small>Generated {new Date(analysis.generated_at).toLocaleString()}</small>
            </> : <p>{request.data?.enabled ? "Generate an analysis for this period." : "Enable insights in settings to generate an analysis."}</p>}
            {error && <p role="alert">{error}{analysis && " Showing the last valid analysis."}</p>}
            <div className="athar-report-actions">{action}
                {analysis && <Button ref={detailTrigger} variant="outline" onClick={() => setView("details")}>View full analysis</Button>}
            </div>
        </>}
        {view === "settings" && <AdminDetailsSheet open title="Dashboard AI Settings" description="Dashboard insights configuration" onClose={() => setView("")}
            returnFocus={() => settingsTrigger.current}>
            <AdminDataState {...settings} retry={() => setSettingsRevision((value) => value + 1)} loadingLabel="Loading dashboard AI settings" />
            {settings.data && <SettingsForm settings={settings.data} scope={scope} onSaved={saved} />}
        </AdminDetailsSheet>}
        {view === "details" && analysis && <AdminDetailsSheet open className="athar-insights-sheet" title="AI Insights"
            description="Detailed analysis for the selected period" onClose={() => setView("")} returnFocus={() => detailTrigger.current}>
            <div className="athar-report-actions"><p>{period} · Generated {new Date(analysis.generated_at).toLocaleString()}</p>{action}{settingsAction}</div>
            {error && <p role="alert">{error} Showing the last valid analysis.</p>}
            <section className="athar-insights-summary"><Sparkles size={22} aria-hidden="true" /><h3>Executive Summary</h3><p>{analysis.summary}</p></section>
            <h3>Signals That Matter</h3>
            <div className="athar-dashboard-row">
                {analysis.findings.filter((finding) => finding.category !== "recommendation").map((finding, index) =>
                    <InsightSignal key={index} finding={finding} growth={growth} currency={analysis.currency ?? scope.currency.toUpperCase()} />)}
            </div>
            <h3>Make Your Next Move</h3>
            <ul className="athar-dashboard-list">{analysis.findings.filter((finding) => finding.category === "recommendation").map((finding, index) => {
                const [path, label] = destinations[finding.destination];
                return <li key={index}><Link to={path}><span><strong>{finding.title}</strong><span>{finding.detail}</span>
                    <small>{finding.priority} priority · {label}</small></span><ArrowUpRight size={17} aria-hidden="true" /></Link></li>;
            })}</ul>
        </AdminDetailsSheet>}
    </ReportCard>;
}
