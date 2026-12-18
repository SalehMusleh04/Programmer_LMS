import { useEffect, useRef, useState } from "react";
import { Outlet } from "react-router-dom";

import AdminHeader from "../components/AdminHeader";
import AdminSidebar from "../components/AdminSidebar";
import AdminMobileMenu from "../components/AdminMobileMenu";
import AdminBreadcrumbs from "../components/AdminBreadcrumbs";

import useAdminLogout from "../hooks/useAdminLogout";
import useMediaQuery from "../hooks/useMediaQuery";

import "../styles/admin-layout.css";

const SIDEBAR_STORAGE_KEY = "athar-admin-sidebar-collapsed";

function getInitialSidebarState() {
    try {
        return localStorage.getItem(SIDEBAR_STORAGE_KEY) === "true";
    } catch {
        return false;
    }
}

export default function AdminLayout() {
    const [desktopCollapsed, setDesktopCollapsed] = useState(getInitialSidebarState);

    const [drawerOpen, setDrawerOpen] = useState(false);

    const menuButtonRef = useRef(null);
    const sidebarToggleRef = useRef(null);

    const isMobile = useMediaQuery("(max-width: 767px)");

    const isCompact = useMediaQuery("(max-width: 1023px)");

    const collapsed = isCompact || desktopCollapsed;

    const { handleLogout, isLoggingOut } = useAdminLogout();

    useEffect(() => {
        const desktopMedia = window.matchMedia("(min-width: 1024px)");

        function handleDesktopChange(event) {
            if (event.matches) {
                setDrawerOpen(false);
            }
        }

        desktopMedia.addEventListener("change", handleDesktopChange);

        return () => {
            desktopMedia.removeEventListener("change", handleDesktopChange);
        };
    }, []);

    function toggleSidebar() {
        if (isCompact) {
            setDrawerOpen(true);
            return;
        }

        const nextCollapsed = !desktopCollapsed;

        setDesktopCollapsed(nextCollapsed);

        try {
            localStorage.setItem(SIDEBAR_STORAGE_KEY, String(nextCollapsed));
        } catch {
            // Sidebar remains usable without storage.
        }
    }

    return (
        <div
            className="admin-layout"
            data-collapsed={collapsed}
        >
            <AdminHeader
                collapsed={collapsed}
                isMobile={isMobile}
                drawerOpen={isCompact && drawerOpen}
                onOpenMenu={() => setDrawerOpen(true)}
                menuButtonRef={menuButtonRef}
                onLogout={handleLogout}
                isLoggingOut={isLoggingOut}
            />

            {!isMobile && (
                <AdminSidebar
                    collapsed={collapsed}
                    onToggle={toggleSidebar}
                    toggleRef={sidebarToggleRef}
                    onLogout={handleLogout}
                    isLoggingOut={isLoggingOut}
                />
            )}

            <main
                id="admin-main-content"
                className="admin-main-content"
            >
                <AdminBreadcrumbs />

                <Outlet />
            </main>

            <AdminMobileMenu
                open={isCompact && drawerOpen}
                onOpenChange={setDrawerOpen}
                onLogout={handleLogout}
                isLoggingOut={isLoggingOut}
                returnFocusRef={isMobile ? menuButtonRef : sidebarToggleRef}
            />
        </div>
    );
}
