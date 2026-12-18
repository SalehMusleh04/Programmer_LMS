import { useState } from "react";
import { Outlet } from "react-router-dom";

import AdminSidebar from "../components/AdminSidebar";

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
            <AdminSidebar
                collapsed={collapsed}
                onToggle={toggleSidebar}
            />

            <main
                id="admin-main-content"
                className="admin-main-content"
            >
                <Outlet />
            </main>
        </div>
    );
}
