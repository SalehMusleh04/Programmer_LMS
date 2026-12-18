import { useState } from "react";
import { avatarSource } from "../../services/usersApi";
import { titleCase } from "../../utils/userManagement";

export function UserAvatar({ user, large = false }) {
    const source = avatarSource(user.avatar);
    const [failedSource, setFailedSource] = useState(null);
    const initials = (user.name || "?").trim().split(/\s+/).slice(0, 2).map((name) => Array.from(name)[0]).join("").toUpperCase() || "?";
    return <span className={`athar-user-avatar ${large ? "large" : ""}`} aria-hidden="true">
        {source && failedSource !== source ? <img src={source} alt="" referrerPolicy="no-referrer" onError={() => setFailedSource(source)} /> : initials}
    </span>;
}

export function UserBadge({ value }) {
    return <span className="athar-user-badge" data-value={value}><span className="athar-badge-dot" aria-hidden="true" />{titleCase(value)}</span>;
}
