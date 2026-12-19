import { DropdownMenu } from "radix-ui";
import { Ban, UserCheck } from "lucide-react";
import { accountAction } from "../../utils/userManagement";
import AdminRowActions from "../ui/AdminRowActions";

export default function UserActionsMenu({ user, onOpen, onAction, viewLabel = "View details" }) {
    const action = onAction && accountAction(user);
    return <AdminRowActions label={`Actions for ${user.name}`} viewLabel={viewLabel} onOpen={() => onOpen(user.id)}>
        {action && <DropdownMenu.Item className={`athar-menu-item ${action === "ban" ? "danger" : ""}`} onSelect={() => onAction(user)}>
            {action === "ban" ? <Ban size={16} /> : <UserCheck size={16} />} {action === "ban" ? "Ban user" : "Unban user"}
        </DropdownMenu.Item>}
    </AdminRowActions>;
}
