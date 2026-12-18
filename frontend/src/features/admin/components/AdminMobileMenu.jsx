import { Dialog } from "radix-ui";
import AdminSidebar from "./AdminSidebar";

import "../styles/admin-mobile-menu.css";

export default function AdminMobileMenu({
    open,
    onOpenChange,
    onLogout,
    isLoggingOut,
    returnFocusRef,
}) {
    function closeMenu() {
        onOpenChange(false);
    }

    return (
        <Dialog.Root
            open={open}
            onOpenChange={onOpenChange}
            modal
        >
            <Dialog.Overlay className="admin-drawer-overlay" />

            <Dialog.Content
                className="admin-mobile-drawer"
                onCloseAutoFocus={(event) => {
                    event.preventDefault();

                    returnFocusRef.current?.focus();
                }}
            >
                <Dialog.Title className="admin-visually-hidden">Admin navigation</Dialog.Title>

                <Dialog.Description className="admin-visually-hidden">
                    Navigate between administration pages.
                </Dialog.Description>

                <AdminSidebar
                    collapsed={false}
                    drawer
                    onToggle={closeMenu}
                    onNavigate={closeMenu}
                    onLogout={onLogout}
                    isLoggingOut={isLoggingOut}
                />
            </Dialog.Content>
        </Dialog.Root>
    );
}
