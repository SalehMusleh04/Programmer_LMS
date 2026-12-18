import { Users, UserCheck, Clock, UserX } from "lucide-react";
import AdminKpiCards from "../ui/AdminKpiCards";

const cards = [
    { key: "total", label: "Total Users", icon: Users, filter: "" },
    { key: "active", label: "Active Users", icon: UserCheck, filter: "active" },
    { key: "pending", label: "Pending Users", icon: Clock, filter: "pending" },
    { key: "banned", label: "Banned Users", icon: UserX, filter: "banned" },
];

export default function UsersKpis(props) {
    return <AdminKpiCards {...props} cards={cards} sectionLabel="Platform-wide user statistics"
        trend="registrations" trendLabel="Registrations" population="accounts" filterLabel="users" />;
}
