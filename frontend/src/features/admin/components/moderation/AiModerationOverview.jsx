import { Bot, CircleAlert, Clock3, Hand, KeyRound, Settings2, ShieldAlert, Sparkles, Zap } from "lucide-react";
import { ReportCard } from "../AdminReportingLayout";
import AdminStatusBadge from "../ui/AdminStatusBadge";
import { Button } from "../ui/Button";
import { connectionStatus, moderationModes } from "../../utils/reporting";

const modeIcons = { manual: Hand, assisted: Sparkles, automatic: Zap };

export default function AiModerationOverview({ settings, connection, stats, retry, openQueue, openFailed, openSettings, openConnection }) {
    const status = connectionStatus(connection.data?.status);
    const mode = settings.data?.mode;
    const ModeIcon = modeIcons[mode] ?? Bot;
    const unavailable = settings.error || connection.error || stats.error;

    return <ReportCard title="AI Moderation Overview">
        <div className="athar-ai-overview">
            <div><Bot size={17} aria-hidden="true" /><span>AI moderation</span>
                {settings.data ? <AdminStatusBadge value={settings.data.enabled ? "active" : "pending"} label={settings.data.enabled ? "Enabled" : "Disabled"} />
                    : <small>{settings.loading ? "Loading…" : "Unavailable"}</small>}</div>
            <div><ModeIcon size={17} aria-hidden="true" /><span>Mode</span>
                <strong>{moderationModes.find(([id]) => id === mode)?.[1] ?? "—"}</strong></div>
            <div><KeyRound size={17} aria-hidden="true" /><span>Gemini</span>
                <AdminStatusBadge value={status.value} label={connection.loading ? "Loading…" : connection.error ? "Unavailable" : status.label} /></div>
        </div>
        {settings.data?.enabled && settings.data.verified_model !== settings.data.model &&
            <p role="status">Analysis is paused. Verify the saved model in AI Settings.</p>}
        {settings.data?.cooldown_until && <p role="status">Quota cooldown until {new Date(settings.data.cooldown_until).toUTCString()}.</p>}
        {stats.data && <div className="athar-ai-queue">
            <button type="button" onClick={() => openQueue("awaiting")}><Clock3 size={17} aria-hidden="true" /><span>Awaiting Analysis</span><strong>{stats.data.awaiting}</strong></button>
            <button type="button" aria-describedby="athar-human-review-help" onClick={() => openQueue("human")}><ShieldAlert size={17} aria-hidden="true" /><span>Needs Human Review</span><strong>{stats.data.human}</strong></button>
            {stats.data.failed != null && <button type="button" onClick={openFailed}><CircleAlert size={17} aria-hidden="true" /><span>Failed analyses</span><strong>{stats.data.failed}</strong></button>}
            <small id="athar-human-review-help">Flagged reviews awaiting an Admin decision.</small>
        </div>}
        {unavailable && <p role="alert">Some moderation information is unavailable. <button className="athar-reset" type="button" onClick={retry}>Retry</button></p>}
        <div className="athar-report-actions athar-ai-overview-actions">
            <Button variant="outline" onClick={openSettings}><Settings2 size={16} /> AI Settings</Button>
            <Button variant="outline" onClick={openConnection}><KeyRound size={16} /> Connection</Button>
        </div>
    </ReportCard>;
}
