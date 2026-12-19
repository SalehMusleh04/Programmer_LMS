import { Dialog } from "radix-ui";
import { Copy, X } from "lucide-react";
import { toast } from "sonner";
import useAdminPortal from "../../hooks/useAdminPortal";

export function AdminFact({ label, value, icon: Icon, copyable = false }) {
    async function copy() {
        try {
            await navigator.clipboard.writeText(value);
            toast.success(`${label} copied.`);
        } catch {
            toast.error("Unable to copy. Select and copy the text instead.");
        }
    }
    return <div className="athar-fact"><span className="athar-fact-icon"><Icon size={19} aria-hidden="true" /></span>
        <div><small>{label}</small><strong>{value || "Not provided"}</strong></div>
        {copyable && value && <button type="button" className="athar-icon-button" aria-label={`Copy ${label}`} onClick={copy}><Copy size={16} /></button>}
    </div>;
}

export default function AdminDetailsSheet({ open, onClose, busy, title, description, closeLabel, returnFocus, footer, overlayChildren, className = "", children }) {
    const container = useAdminPortal();
    if (!container) return null;

    return <Dialog.Root open={open} onOpenChange={(next) => { if (!next && !busy) onClose(); }}>
        <Dialog.Portal container={container}>
            <Dialog.Overlay className="athar-overlay" />
            <Dialog.Content className={`athar-sheet ${className}`}
                onEscapeKeyDown={(event) => { if (busy) event.preventDefault(); }}
                onPointerDownOutside={(event) => { if (busy) event.preventDefault(); }}
                onCloseAutoFocus={(event) => {
                    const target = returnFocus?.();
                    if (target?.isConnected) { event.preventDefault(); target.focus(); }
                }}>
                <header className="athar-sheet-header">
                    <Dialog.Title>{title}</Dialog.Title>
                    <Dialog.Description className="admin-visually-hidden">{description}</Dialog.Description>
                    <Dialog.Close asChild><button type="button" className="athar-icon-button" aria-label={closeLabel ?? `Close ${title}`} disabled={busy}><X size={22} /></button></Dialog.Close>
                </header>
                <div className="athar-sheet-body">{children}</div>
                {footer && <footer className="athar-sheet-footer">{footer}</footer>}
                {overlayChildren}
            </Dialog.Content>
        </Dialog.Portal>
    </Dialog.Root>;
}
