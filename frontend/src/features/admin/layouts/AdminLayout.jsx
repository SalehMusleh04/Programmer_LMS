import { useState } from "react";
import { Outlet } from "react-router-dom";

import AdminHeader from "../components/AdminHeader";
import AdminSidebar from "../components/AdminSidebar";
import AdminBreadcrumbs from "../components/AdminBreadcrumbs";

import useAdminLogout from "../hooks/useAdminLogout";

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
    const [collapsed, setCollapsed] = useState(getInitialSidebarState);

    const { handleLogout, isLoggingOut } = useAdminLogout();

    function toggleSidebar() {
        const nextCollapsed = !collapsed;

        setCollapsed(nextCollapsed);

        try {
            localStorage.setItem(SIDEBAR_STORAGE_KEY, String(nextCollapsed));
        } catch {
            // Sidebar remains usable without persistent storage.
        }
    }

    return (
        <div
            className="admin-layout"
            data-collapsed={collapsed}
        >
            <AdminHeader
                collapsed={collapsed}
                onLogout={handleLogout}
                isLoggingOut={isLoggingOut}
            />

            <AdminSidebar
                collapsed={collapsed}
                onToggle={toggleSidebar}
                onLogout={handleLogout}
                isLoggingOut={isLoggingOut}
            />

            <main
                id="admin-main-content"
                className="admin-main-content"
            >
                <AdminBreadcrumbs />

                <Outlet />
            </main>
        </div>
    );
}
