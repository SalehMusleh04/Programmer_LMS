import useAdminPortal from "../../hooks/useAdminPortal";
import { AlertDialog } from "radix-ui";
import { Ban, UserCheck } from "lucide-react";
import { Button } from "./Button";
import { Spinner } from "./Spinner";

export default function AdminConfirmDialog({ confirmation, busy, onClose, onConfirm, options, children }) {
    const container = useAdminPortal();
    const ban = options?.danger ?? confirmation?.action === "ban";
    const Icon = ban ? Ban : UserCheck;
    if (!container) return null;
    return (
        <AlertDialog.Root open={!!confirmation} onOpenChange={(open) => { if (!open) onClose(); }}>
            <AlertDialog.Portal container={container}>
            <AlertDialog.Overlay className="athar-overlay athar-confirm-overlay" />
            <AlertDialog.Content className="athar-confirm" onEscapeKeyDown={(event) => { if (busy) event.preventDefault(); }}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    requestAnimationFrame(() => {
                        const target = options?.focus?.() || document.querySelector(".athar-sheet .athar-sheet-action:not(:disabled)") || document.querySelector("#athar-users-heading");
                        target?.focus();
                    });
                }}>
                <span className="athar-confirm-icon" data-danger={ban}><Icon size={25} /></span>
                <AlertDialog.Title>{options?.title ?? (ban ? "Ban user?" : "Unban user?")}</AlertDialog.Title>
                <AlertDialog.Description>
                    {confirmation?.user?.name ? <strong>{confirmation.user.name}. </strong> : null}
                    {options?.description ?? (ban ? "This account will lose access and its sessions will be revoked. User data will be retained." : "Account access will be restored according to the user's role and application status.")}
                </AlertDialog.Description>
                {children}
                <div className="athar-confirm-actions">
                    <AlertDialog.Cancel asChild><Button variant="outline" disabled={busy}>Cancel</Button></AlertDialog.Cancel>
                    <Button variant={ban ? "destructive" : "default"} disabled={busy} onClick={onConfirm}>{busy && <Spinner />}{options?.label ?? (ban ? "Ban user" : "Unban user")}</Button>
                </div>
            </AlertDialog.Content>
            </AlertDialog.Portal>
        </AlertDialog.Root>
    );
}
