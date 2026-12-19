import { DropdownMenu } from "radix-ui";
import { Ellipsis, Eye } from "lucide-react";
import useAdminPortal from "../../hooks/useAdminPortal";

export default function AdminRowActions({ label, viewLabel = "View details", onOpen, children }) {
    const container = useAdminPortal();
    return <div onClick={(event) => event.stopPropagation()}>
        <DropdownMenu.Root>
            <DropdownMenu.Trigger asChild>
                <button type="button" className="athar-icon-button" aria-label={label}><Ellipsis size={20} /></button>
            </DropdownMenu.Trigger>
            <DropdownMenu.Portal container={container}>
                <DropdownMenu.Content className="athar-user-menu" align="end" sideOffset={6} collisionPadding={12}>
                    <DropdownMenu.Item className="athar-menu-item" onSelect={onOpen}><Eye size={16} /> {viewLabel}</DropdownMenu.Item>
                    {children}
                </DropdownMenu.Content>
            </DropdownMenu.Portal>
        </DropdownMenu.Root>
    </div>;
}
