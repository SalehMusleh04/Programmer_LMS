import { Dialog } from "radix-ui";
import InstructorSidebar from "./InstructorSidebar";

import "../../admin/styles/admin-mobile-menu.css";

export default function InstructorMobileMenu({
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
                <Dialog.Title className="admin-visually-hidden">Instructor navigation</Dialog.Title>

                <Dialog.Description className="admin-visually-hidden">
                    Navigate between instructor pages.
                </Dialog.Description>

                <InstructorSidebar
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
