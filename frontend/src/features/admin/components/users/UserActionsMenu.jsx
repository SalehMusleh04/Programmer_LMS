import useAdminPortal from "../../hooks/useAdminPortal";
import { DropdownMenu } from "radix-ui";
import { Ellipsis, Eye, Ban, UserCheck } from "lucide-react";
import { accountAction } from "../../utils/userManagement";

export default function UserActionsMenu({ user, onOpen, onAction, viewLabel = "View details" }) {
    const container = useAdminPortal();
    const action = onAction && accountAction(user);
    return (
        <div onClick={(event) => event.stopPropagation()}>
            <DropdownMenu.Root>
                <DropdownMenu.Trigger asChild>
                    <button type="button" className="athar-icon-button" aria-label={`Actions for ${user.name}`}><Ellipsis size={20} /></button>
                </DropdownMenu.Trigger>
                <DropdownMenu.Portal container={container}>
                    <DropdownMenu.Content className="athar-user-menu" align="end" sideOffset={6} collisionPadding={12}>
                        <DropdownMenu.Item className="athar-menu-item" onSelect={() => onOpen(user.id)}><Eye size={16} /> {viewLabel}</DropdownMenu.Item>
                        {action && <DropdownMenu.Item className={`athar-menu-item ${action === "ban" ? "danger" : ""}`} onSelect={() => onAction(user)}>
                            {action === "ban" ? <Ban size={16} /> : <UserCheck size={16} />} {action === "ban" ? "Ban user" : "Unban user"}
                        </DropdownMenu.Item>}
                    </DropdownMenu.Content>
                </DropdownMenu.Portal>
            </DropdownMenu.Root>
        </div>
    );
}
