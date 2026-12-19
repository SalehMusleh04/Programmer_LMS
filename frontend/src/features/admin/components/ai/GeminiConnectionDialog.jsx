import { useState } from "react";
import { Dialog } from "radix-ui";
import { ExternalLink, KeyRound } from "lucide-react";
import AdminStatusBadge from "../ui/AdminStatusBadge";
import { Button } from "../ui/Button";
import { Input } from "../ui/Input";
import { Label } from "../ui/Label";
import { Spinner } from "../ui/Spinner";
import useAdminPortal from "../../hooks/useAdminPortal";
import { saveConnection, testConnection } from "../../services/adminAiApi";
import { adminAiErrorMessage, connectionStatus } from "../../utils/reporting";

export default function GeminiConnectionDialog({ onClose, connection, onChanged, returnFocus }) {
    const portal = useAdminPortal();
    const [key, setKey] = useState("");
    const [busy, setBusy] = useState("");
    const [notice, setNotice] = useState("");
    const [error, setError] = useState("");
    const [saved, setSaved] = useState(null);
    const info = saved ?? connection;
    const status = connectionStatus(info?.status);

    async function submit(action) {
        setBusy(action);
        setError("");
        setNotice("");
        try {
            if (action === "save") {
                const result = await saveConnection(key.trim());
                setSaved(result);
                setKey("");
                setNotice("Gemini API key saved.");
            } else {
                await testConnection(key.trim());
                if (!key.trim() && info?.has_key) setSaved({ ...info, status: "connected" });
                setNotice(key.trim() ? "This key connected successfully. Save it to use it for Admin AI features." : "The saved key connected successfully.");
            }
            onChanged(action);
        } catch (problem) {
            if (action === "test" && !key.trim() && info?.has_key) {
                setSaved({ ...info, status: "connection_error" });
                onChanged(action);
            }
            setError(adminAiErrorMessage(problem));
        } finally { setBusy(""); }
    }

    if (!portal) return null;
    return <Dialog.Root open onOpenChange={(open) => { if (!open && !busy) onClose(); }}>
        <Dialog.Portal container={portal}>
            <Dialog.Overlay className="athar-overlay athar-confirm-overlay" />
            <Dialog.Content className="athar-confirm athar-gemini-dialog" onEscapeKeyDown={(event) => { if (busy) event.preventDefault(); }}
                onPointerDownOutside={(event) => { if (busy) event.preventDefault(); }}
                onCloseAutoFocus={(event) => { const target = returnFocus?.(); if (target) { event.preventDefault(); target.focus(); } }}>
                <div className="athar-settings-intro athar-gemini-intro"><span className="athar-gemini-icon"><KeyRound size={22} aria-hidden="true" /></span>
                    <div><Dialog.Title>Gemini Connection</Dialog.Title>
                        <Dialog.Description>This key is shared by Review Moderation and Dashboard AI Insights.</Dialog.Description></div>
                </div>
                <div className="athar-gemini-status"><strong>Google Gemini</strong><AdminStatusBadge value={status.value} label={status.label} />
                    {info?.has_key && <span aria-label="Saved key is masked">Saved key ••••••••</span>}</div>
                <div className="athar-settings-control">
                    <Label htmlFor="athar-gemini-api-key">{info?.has_key ? "Replacement API key" : "Gemini API key"}</Label>
                    <Input id="athar-gemini-api-key" type="password" autoComplete="off" value={key} maxLength={200} disabled={!!busy}
                        onChange={(event) => { setKey(event.target.value); setNotice(""); setError(""); }} />
                    <a className="athar-gemini-link" href="https://aistudio.google.com/app/apikey" target="_blank" rel="noopener noreferrer">
                        <KeyRound size={16} aria-hidden="true" /><span>Get an API key in Google AI Studio</span>
                        <ExternalLink size={14} aria-hidden="true" />
                    </a>
                </div>
                {notice && <p role="status">{notice}</p>}{error && <p className="athar-error-text" role="alert">{error}</p>}
                {!key.trim() && !info?.has_key && <p>Enter a key to test or save the connection.</p>}
                <div className="athar-gemini-actions">
                    <Button variant="outline" onClick={() => submit("test")} disabled={!!busy || (!key.trim() && !info?.has_key)}>
                        {busy === "test" && <Spinner />}Test Connection
                    </Button>
                    <div className="athar-report-actions">
                        <Dialog.Close asChild><Button variant="outline" disabled={!!busy}>Cancel</Button></Dialog.Close>
                        <Button onClick={() => submit("save")} disabled={!!busy || !key.trim()}>{busy === "save" && <Spinner />}Save</Button>
                    </div>
                </div>
            </Dialog.Content>
        </Dialog.Portal>
    </Dialog.Root>;
}
