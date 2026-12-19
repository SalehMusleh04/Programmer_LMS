import { useState } from "react";
import { avatarSource } from "../../services/usersApi";
import AdminStatusBadge from "../ui/AdminStatusBadge";

export function UserAvatar({ user, large = false }) {
    const source = avatarSource(user.avatar);
    const [failedSource, setFailedSource] = useState(null);
    const initials = (user.name || "?").trim().split(/\s+/).slice(0, 2).map((name) => Array.from(name)[0]).join("").toUpperCase() || "?";
    return <span className={`athar-user-avatar ${large ? "large" : ""}`} aria-hidden="true">
        {source && failedSource !== source ? <img src={source} alt="" referrerPolicy="no-referrer" onError={() => setFailedSource(source)} /> : initials}
    </span>;
}

export function UserBadge({ value }) {
    return <AdminStatusBadge value={value} />;
}
