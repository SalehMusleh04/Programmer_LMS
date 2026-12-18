import useAdminPortal from "../../hooks/useAdminPortal";
import { Dialog } from "radix-ui";
import { X, Mail, Phone, UserRound, ShieldCheck, Fingerprint, CalendarPlus, Clock, Copy, Ban, UserCheck, Text } from "lucide-react";
import { toast } from "sonner";
import { Button } from "../ui/Button";
import { UserAvatar, UserBadge } from "./UserIdentity";
import { accountAction, formatDate } from "../../utils/userManagement";
import AdminDataState from "../ui/AdminDataState";
import RoleAccountProfile from "./RoleAccountProfile";

function Fact({ label, value, icon: Icon, copyable = false }) {
    async function copy() {
        try {
            await navigator.clipboard.writeText(value);
            toast.success(`${label} copied.`);
        } catch {
            toast.error("Unable to copy. Select and copy the text instead.");
        }
    }
    return <div className="athar-fact"><span className="athar-fact-icon"><Icon size={19} aria-hidden="true" /></span><div><small>{label}</small><strong>{value || "Not provided"}</strong></div>
        {copyable && value && <button type="button" className="athar-icon-button" aria-label={`Copy ${label}`} onClick={copy}><Copy size={16} /></button>}
    </div>;
}

export default function UserDetailsSheet({ open, onClose, details, validId, retry, onAction, busy, title = "User Details", onDetailPage, children }) {
    const container = useAdminPortal();
    const user = details.data;
    const action = accountAction(user);
    if (!container) return null;
    return (
        <Dialog.Root open={open} onOpenChange={(next) => { if (!next && !busy) onClose(); }}>
            <Dialog.Portal container={container}>
            <Dialog.Overlay className="athar-overlay" />
            <Dialog.Content className="athar-sheet" onEscapeKeyDown={(event) => { if (busy) event.preventDefault(); }}
                onPointerDownOutside={(event) => { if (busy) event.preventDefault(); }}
                onCloseAutoFocus={(event) => { event.preventDefault(); document.querySelector("#athar-users-heading")?.focus(); }}>
                <header className="athar-sheet-header">
                    <Dialog.Title>{title}</Dialog.Title>
                    <Dialog.Description className="admin-visually-hidden">Review account information and manage access.</Dialog.Description>
                    <Dialog.Close asChild><button type="button" className="athar-icon-button" aria-label="Close user details" disabled={busy}><X size={22} /></button></Dialog.Close>
                </header>
                <div className="athar-sheet-body">
                    {!validId ? <AdminDataState empty message="Invalid user ID" /> : <AdminDataState loading={details.loading} error={details.error} retry={retry} />}
                    {validId && user && <>
                        <div className="athar-user-profile">
                            <UserAvatar user={user} large />
                            <div><h3>{user.name}</h3><p>{user.email}</p><div className="athar-badge-row"><UserBadge value={user.role} /><UserBadge value={user.status} /></div></div>
                        </div>
                        <section className="athar-sheet-section">
                            <h3><span className="athar-section-icon"><UserRound size={20} /></span>Personal Information</h3>
                            <div className="athar-contact-card">
                                <Fact icon={Mail} label="Email address" value={user.email} copyable />
                                <Fact icon={Phone} label="Phone number" value={user.phone} copyable />
                            </div>
                            <div className="athar-about"><span><Text size={18} /> About</span><p>{user.bio || "No biography provided."}</p></div>
                        </section>
                        <section className="athar-sheet-section">
                            <h3><span className="athar-section-icon"><ShieldCheck size={20} /></span>Account Information</h3>
                            <div className="athar-fact-grid">
                                <Fact icon={Fingerprint} label="User ID" value={`#${user.id}`} />
                                <Fact icon={ShieldCheck} label="Email verification" value={user.email_verified_at ? "Verified" : "Not verified"} />
                                <Fact icon={CalendarPlus} label="Joined date (UTC)" value={formatDate(user.created_at)} />
                                <Fact icon={Clock} label="Last updated (UTC)" value={formatDate(user.updated_at)} />
                            </div>
                        </section>
                        {user.profile && <RoleAccountProfile user={user} onPage={onDetailPage} />}
                    </>}
                </div>
                {user && validId && <footer className="athar-sheet-footer">
                    {action ? <Button className="athar-sheet-action" variant={action === "ban" ? "destructive" : "default"} disabled={busy} onClick={() => onAction(user)}>
                        {action === "ban" ? <Ban size={18} /> : <UserCheck size={18} />} {action === "ban" ? "Ban User" : "Unban User"}
                    </Button> : <span>Administrator accounts are read-only.</span>}
                </footer>}
                {children}
            </Dialog.Content>
            </Dialog.Portal>
        </Dialog.Root>
    );
}
