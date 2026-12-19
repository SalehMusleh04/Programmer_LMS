import { titleCase } from "../../utils/userManagement";

export default function AdminStatusBadge({ value, label }) {
    return <span className="athar-user-badge" data-value={value}>
        <span className="athar-badge-dot" aria-hidden="true" />{label ?? titleCase(value)}
    </span>;
}
