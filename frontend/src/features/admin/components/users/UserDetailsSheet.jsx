import { Mail, Phone, UserRound, ShieldCheck, Fingerprint, CalendarPlus, Clock, Ban, UserCheck, Text } from "lucide-react";
import { Button } from "../ui/Button";
import { UserAvatar, UserBadge } from "./UserIdentity";
import { accountAction, formatDate } from "../../utils/userManagement";
import AdminDataState from "../ui/AdminDataState";
import RoleAccountProfile from "./RoleAccountProfile";

import AdminDetailsSheet, { AdminFact as Fact } from "../ui/AdminDetailsSheet";

export default function UserDetailsSheet({ open, onClose, details, validId, retry, onAction, busy, title = "User Details", onDetailPage, children }) {
    const user = details.data;
    const action = accountAction(user);
    const footer = user && validId && (action
        ? <Button className="athar-sheet-action" variant={action === "ban" ? "destructive" : "default"} disabled={busy} onClick={() => onAction(user)}>
            {action === "ban" ? <Ban size={18} /> : <UserCheck size={18} />} {action === "ban" ? "Ban User" : "Unban User"}
        </Button>
        : <span>Administrator accounts are read-only.</span>);

    return <AdminDetailsSheet open={open} onClose={onClose} busy={busy} title={title}
        description="Review account information and manage access." closeLabel="Close user details"
        returnFocus={() => document.querySelector("#athar-users-heading")} footer={footer} overlayChildren={children}>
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
    </AdminDetailsSheet>;
}
