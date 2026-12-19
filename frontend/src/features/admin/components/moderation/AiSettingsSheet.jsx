import { useCallback, useState } from "react";
import { Switch, Tabs } from "radix-ui";
import { ArrowUpRight, Bot, BrainCircuit, FlaskConical, Hand, MessageSquareText, Settings, Sparkles, Zap } from "lucide-react";
import { toast } from "sonner";
import AdminConfirmDialog from "../ui/AdminConfirmDialog";
import AdminDetailsSheet from "../ui/AdminDetailsSheet";
import AdminDataState from "../ui/AdminDataState";
import AdminSelect from "../ui/AdminSelect";
import AdminStatusBadge from "../ui/AdminStatusBadge";
import { Button } from "../ui/Button";
import { Label } from "../ui/Label";
import { Spinner } from "../ui/Spinner";
import useAdminRequest from "../../hooks/useAdminRequest";
import { getModels, saveModeration, testPrompt } from "../../services/adminAiApi";
import { titleCase } from "../../utils/userManagement";
import { adminAiErrorMessage, connectionStatus, moderationModes } from "../../utils/reporting";

const tabs = [
    ["general", "General", Settings],
    ["model", "AI Model", BrainCircuit],
    ["instructions", "Instructions", MessageSquareText],
];
const modeDetails = {
    manual: [Hand, "AI analyzes reviews only when requested by an administrator."],
    assisted: [Sparkles, "AI analyzes reviews while administrators make moderation decisions."],
    automatic: [Zap, "AI analyzes and moderates reviews according to the configured rules."],
};
const values = ({ enabled, mode, model, instructions }) => ({ enabled, mode, model, instructions });

function General({ form, update }) {
    return <div className="athar-settings-stack">
        <div className="athar-settings-intro">
            <span className="athar-section-icon"><Bot size={20} /></span>
            <div><h3>AI Moderation</h3><p>Choose how Gemini helps review course and instructor feedback.</p></div>
        </div>
        <div className="athar-settings-toggle">
            <div><Label htmlFor="athar-ai-enabled">Enable AI moderation</Label>
                <p id="athar-ai-enabled-description">When disabled, review analysis stops. Manual moderation stays available.</p></div>
            <Switch.Root className="athar-ai-switch" id="athar-ai-enabled" checked={form.enabled}
                aria-describedby="athar-ai-enabled-description" onCheckedChange={(checked) => update("enabled", checked)}>
                <Switch.Thumb />
            </Switch.Root>
        </div>
        <fieldset className="athar-settings-modes">
            <legend>Moderation mode</legend>
            {moderationModes.map(([id, name]) => {
                const [Icon, description] = modeDetails[id];
                return <label key={id} className="athar-settings-mode">
                    <input className="admin-visually-hidden" type="radio" name="athar-ai-mode" value={id}
                        checked={form.mode === id} onChange={() => update("mode", id)} />
                    <span className="athar-section-icon"><Icon size={18} /></span>
                    <span><strong>{name}</strong><small>{description}</small></span>
                    <span className="athar-settings-radio" aria-hidden="true" />
                </label>;
            })}
        </fieldset>
        <p>Administrators can override AI moderation decisions at any time.</p>
    </div>;
}

function Models({ form, update, connection, settings, openConnection, portal }) {
    const [attempt, setAttempt] = useState(0);
    // Request identity changes when an administrator checks availability.
    // eslint-disable-next-line react-hooks/exhaustive-deps
    const load = useCallback((signal) => getModels(signal), [attempt]);
    const request = useAdminRequest(load, attempt > 0 && !!connection.data?.has_key);
    const models = request.data ?? [];
    const selected = models.find((model) => model.id === form.model);
    const choices = models.filter((model) => model.available);
    if (!choices.some(({ id }) => id === form.model)) choices.unshift(selected ?? { id: form.model });
    const status = connectionStatus(connection.data?.status);
    const hasKey = connection.data?.has_key;
    const verified = settings.model === form.model && settings.verified_model === form.model;

    return <div className="athar-settings-stack">
        <section className="athar-settings-provider" aria-labelledby="athar-provider-name">
            <div className="athar-settings-intro"><span className="athar-section-icon"><BrainCircuit size={19} /></span>
                <div><h3 id="athar-provider-name">Google Gemini</h3><p>AI provider for review moderation</p></div>
                <AdminStatusBadge value={status.value} label={connection.loading ? "Loading" : connection.error ? "Status unavailable" : status.label} />
            </div>
            <Button id="athar-manage-gemini" variant="outline" onClick={openConnection}>Manage connection <ArrowUpRight size={15} aria-hidden="true" /></Button>
        </section>
        <div className="athar-settings-control">
            <span>Gemini model</span>
            <AdminSelect label="Gemini model" value={form.model} options={choices.map(({ id, display_name: name }) => [id, name ? `${name} · ${id}` : id])}
                onChange={(id) => update("model", id)} portalContainer={portal} collisionBoundary={portal?.closest('[role="dialog"]')} />
        </div>
        <p>Reviews uses text input and structured output for classification and recommendations.</p>
        <p role="status">{selected && !selected.available ? "The selected model is unavailable in this project's model catalog."
            : form.model !== settings.model ? "Save the selected model, then run Test Instructions to verify it."
                : verified ? "Generation verified for the saved model."
                    : selected?.available ? "Listed in the catalog. Run Test Instructions to verify the saved model."
                        : "Check which compatible models are available for this project."}</p>
        <p>Google documents a free tier for the compatible models. Project access and quota can vary.</p>
        <Button variant="outline" disabled={!hasKey || request.loading} onClick={() => setAttempt((value) => value + 1)}>
            {request.loading && <Spinner />}Check model availability
        </Button>
        {!hasKey && <p>Save a Gemini API key to check which models your project can access.</p>}
        {request.error && <p className="athar-error-text" role="alert">{adminAiErrorMessage(request.error)}</p>}
    </div>;
}

function Instructions({ form, update, connection, result, busy, onTest }) {
    const [sample, setSample] = useState("");
    return <div className="athar-settings-stack">
        <div className="athar-settings-control">
            <Label htmlFor="athar-ai-instructions">Custom instructions</Label>
            <p id="athar-instructions-help">Add guidance for interpreting reviews. The protected moderation rules always take priority.</p>
            <textarea id="athar-ai-instructions" aria-describedby="athar-instructions-help" maxLength={2000} value={form.instructions}
                placeholder="Example: Consider constructive criticism of the course pace legitimate feedback."
                onChange={(event) => update("instructions", event.target.value)} />
            <Button variant="outline" disabled={!form.instructions} onClick={() => update("instructions", "")}>Reset to default</Button>
        </div>
        <section className="athar-settings-playground" aria-labelledby="athar-playground-heading">
            <div className="athar-settings-intro"><span className="athar-section-icon"><FlaskConical size={20} /></span>
                <div><h3 id="athar-playground-heading">Prompt Playground</h3><p>Try your current instructions on a sample. Testing does not modify reviews.</p></div>
            </div>
            <Label htmlFor="athar-ai-sample">Sample review</Label>
            <textarea id="athar-ai-sample" maxLength={1000} value={sample} onChange={(event) => setSample(event.target.value)}
                placeholder="Enter a synthetic review without personal information." />
            <Button variant="outline" disabled={!!busy || !sample.trim() || !connection.data?.has_key} onClick={() => onTest(sample)}>
                {busy === "test" && <Spinner />}Test Instructions
            </Button>
            {!connection.data?.has_key && <p>Save a Gemini API key before testing instructions.</p>}
            {result && <dl className="athar-settings-result" role="status">
                <div><dt>Model verification</dt><dd>{result.verified ? "Saved model verified." : "Preview only. Save the selected model and run this test again to verify it."}</dd></div>
                <div><dt>Classification</dt><dd>{titleCase(result.classification.replaceAll("_", " "))}</dd></div>
                <div><dt>Recommended action</dt><dd>{titleCase(result.recommendation.replaceAll("_", " "))}</dd></div>
                <div><dt>{result.explanation_source === "policy" ? "Athar policy rationale" : "Reasoning"}</dt><dd dir="auto">{result.explanation}</dd></div>
            </dl>}
        </section>
    </div>;
}

function SettingsForm({ open, settings, connection, connectionRevision, onClose, returnFocus, openConnection, onSaved, onTested }) {
    const [saved, setSaved] = useState(settings);
    const [form, setForm] = useState(() => values(settings));
    const [draftResult, setDraftResult] = useState(null);
    const [busy, setBusy] = useState("");
    const [error, setError] = useState("");
    const [discard, setDiscard] = useState(false);
    const [portal, setPortal] = useState(null);
    const [tab, setTab] = useState("general");
    const dirty = Object.keys(form).some((key) => form[key] !== saved[key]);
    const update = (key, value) => { setDraftResult(null); setForm((current) => ({ ...current, [key]: value })); };
    const requestClose = () => { if (dirty) setDiscard(true); else onClose(); };
    const close = () => { setDiscard(false); onClose(); };

    async function action(kind, sample) {
        setBusy(kind);
        setError("");
        try {
            if (kind === "save") {
                const next = await saveModeration(form);
                setSaved(next);
                setForm(values(next));
                toast.success("AI settings saved.");
                onSaved(next);
            } else {
                setDraftResult(null);
                const result = await testPrompt({ model: form.model, instructions: form.instructions, comment: sample });
                setDraftResult(result);
                onTested(result, form.model);
            }
        } catch (problem) { setError(adminAiErrorMessage(problem)); }
        finally { setBusy(""); }
    }

    const footer = <div className="athar-settings-footer">
        <span role="status">{dirty ? "Unsaved changes" : `Saved · ${saved.enabled ? "Enabled" : "Disabled"}`}</span>
        <div className="athar-report-actions">
            <Button variant="outline" id="athar-ai-cancel" disabled={!!busy} onClick={requestClose}>Cancel</Button>
            <Button disabled={!!busy || !dirty} onClick={() => action("save")}>{busy === "save" && <Spinner />}Save Changes</Button>
        </div>
    </div>;

    return <AdminDetailsSheet open={open} onClose={requestClose} busy={!!busy} title="AI Settings"
        description="Manage review moderation, Gemini model, and instructions." returnFocus={returnFocus} footer={footer}
        overlayChildren={<>
            <div ref={setPortal} className="athar-settings-portal" />
            <AdminConfirmDialog confirmation={discard ? {} : null} onClose={() => setDiscard(false)} onConfirm={close}
                options={{ title: "Discard unsaved changes?", description: "Your saved AI settings will stay in effect.",
                    label: "Discard changes", danger: true, focus: () => document.querySelector("#athar-ai-cancel") }} />
        </>}>
        <Tabs.Root value={tab} onValueChange={(value) => { setTab(value); setError(""); }} className="athar-settings-stack">
            <Tabs.List aria-label="AI settings sections" className="athar-role-tabs athar-settings-tabs">
                {tabs.map(([value, label, Icon]) => <Tabs.Trigger key={value} value={value} aria-pressed={tab === value}>
                    <Icon size={16} aria-hidden="true" />{label}
                </Tabs.Trigger>)}
            </Tabs.List>
            <Tabs.Content value="general"><General form={form} update={update} /></Tabs.Content>
            <Tabs.Content value="model" forceMount hidden={tab !== "model"}>
                <Models key={connectionRevision} form={form} update={update} connection={connection} settings={settings} openConnection={openConnection} portal={portal} />
            </Tabs.Content>
            <Tabs.Content value="instructions" forceMount hidden={tab !== "instructions"}>
                <Instructions form={form} update={update} connection={connection} busy={busy} result={draftResult} onTest={(sample) => action("test", sample)} />
            </Tabs.Content>
        </Tabs.Root>
        {error && <p className="athar-error-text" role="alert">{error}</p>}
    </AdminDetailsSheet>;
}

export default function AiSettingsSheet({ open, settings, onClose, returnFocus, retry, ...props }) {
    if (!open) return null;
    if (settings.data) return <SettingsForm open settings={settings.data} onClose={onClose} returnFocus={returnFocus} {...props} />;
    return <AdminDetailsSheet open onClose={onClose} title="AI Settings" description="Manage AI moderation." returnFocus={returnFocus}>
        <AdminDataState {...settings} retry={retry} loadingLabel="Loading AI settings" />
    </AdminDetailsSheet>;
}
