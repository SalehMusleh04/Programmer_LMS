import { Users, UserCheck, Clock, UserX } from "lucide-react";
import AdminKpiCards from "../ui/AdminKpiCards";

export default function UsersKpis({ label = "Users", ...props }) {
    const cards = [
        { key: "total", label: `Total ${label}`, icon: Users, filter: "" },
        { key: "active", label: `Active ${label}`, icon: UserCheck, filter: "active" },
        { key: "pending", label: `Pending ${label}`, icon: Clock, filter: "pending" },
        { key: "banned", label: `Banned ${label}`, icon: UserX, filter: "banned" },
    ];
    return <AdminKpiCards {...props} cards={cards} sectionLabel={label === "Users" ? "Platform-wide user statistics" : `${label} statistics`}
        trend="registrations" trendLabel="Registrations" population="accounts" filterLabel={label.toLowerCase()} />;
}
