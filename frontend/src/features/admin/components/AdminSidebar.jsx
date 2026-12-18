import { useState } from "react";
import { useDispatch } from "react-redux";
import { NavLink, useNavigate } from "react-router-dom";

import { PanelLeftClose, PanelLeftOpen, LoaderCircle } from "lucide-react";

import { motion, useReducedMotion } from "motion/react";

import { logout } from "../../../store/authSlice";
import { adminNavigation } from "../routes/adminNavigation";

const sidebarVariants = {
    hidden: {
        opacity: 0,
        x: -12,
    },
    visible: {
        opacity: 1,
        x: 0,
        transition: {
            duration: 0.4,
            ease: "easeOut",
        },
    },
};

const navigationVariants = {
    hidden: {},
    visible: {
        transition: {
            staggerChildren: 0.035,
        },
    },
};

const groupVariants = {
    hidden: {},
    visible: {
        transition: {
            staggerChildren: 0.035,
        },
    },
};

const itemVariants = {
    hidden: {
        opacity: 0,
        x: -6,
    },
    visible: {
        opacity: 1,
        x: 0,
        transition: {
            duration: 0.25,
            ease: "easeOut",
        },
    },
};

export default function AdminSidebar({ collapsed = false, onToggle }) {
    const dispatch = useDispatch();
    const navigate = useNavigate();
    const reducedMotion = useReducedMotion();

    const [isLoggingOut, setIsLoggingOut] = useState(false);

    const overviewGroup = adminNavigation.find((group) => group.id === "overview");

    async function handleLogout() {
        if (isLoggingOut) return;

        setIsLoggingOut(true);

        try {
            await dispatch(logout()).unwrap();
        } catch {
            window.alert(
                "You have been signed out locally, but server logout could not be confirmed.",
            );
        } finally {
            setIsLoggingOut(false);

            navigate("/admin/login", {
                replace: true,
            });
        }
    }

    function renderNavigationItem(item) {
        const Icon = item.action === "logout" && isLoggingOut ? LoaderCircle : item.icon;

        const content = (
            <>
                <span className="admin-nav-icon">
                    <Icon
                        size={18}
                        aria-hidden="true"
                        className={
                            item.action === "logout" && isLoggingOut
                                ? "admin-nav-spinner"
                                : undefined
                        }
                    />
                </span>

                {!collapsed && (
                    <span className="admin-nav-label">
                        {item.action === "logout" && isLoggingOut ? "Signing out..." : item.label}
                    </span>
                )}
            </>
        );

        if (item.action === "logout") {
            return (
                <button
                    type="button"
                    className="admin-nav-item admin-nav-logout"
                    onClick={handleLogout}
                    disabled={isLoggingOut}
                    aria-label={isLoggingOut ? "Signing out" : item.label}
                    aria-busy={isLoggingOut}
                    title={collapsed ? item.label : undefined}
                >
                    {content}
                </button>
            );
        }

        if (!item.available) {
            return (
                <span
                    className="admin-nav-item is-disabled"
                    aria-disabled="true"
                    aria-label={`${item.label} — Not available yet`}
                    title={collapsed ? `${item.label} — Not available yet` : undefined}
                >
                    {content}
                </span>
            );
        }

        return (
            <NavLink
                to={item.path}
                end={item.end}
                aria-label={item.label}
                title={collapsed ? item.label : undefined}
                className={({ isActive }) => `admin-nav-item${isActive ? " is-active" : ""}`}
            >
                {content}
            </NavLink>
        );
    }

    return (
        <motion.aside
            className="admin-sidebar"
            variants={sidebarVariants}
            initial={reducedMotion ? false : "hidden"}
            animate="visible"
        >
            <div className="admin-sidebar-toolbar">
                {!collapsed && <h2 className="admin-nav-group-label">{overviewGroup?.label}</h2>}

                <button
                    type="button"
                    className="admin-sidebar-toggle"
                    onClick={onToggle}
                    aria-label={collapsed ? "Expand sidebar" : "Collapse sidebar"}
                    aria-expanded={!collapsed}
                    aria-controls="admin-sidebar-navigation"
                    title={collapsed ? "Expand sidebar" : "Collapse sidebar"}
                >
                    {collapsed ? (
                        <PanelLeftOpen
                            size={16}
                            aria-hidden="true"
                        />
                    ) : (
                        <PanelLeftClose
                            size={16}
                            aria-hidden="true"
                        />
                    )}
                </button>
            </div>

            <motion.nav
                id="admin-sidebar-navigation"
                className="admin-sidebar-nav"
                aria-label="Admin navigation"
                variants={navigationVariants}
            >
                {adminNavigation.map((group) => (
                    <motion.div
                        key={group.id}
                        className="admin-nav-group"
                        variants={groupVariants}
                    >
                        {!collapsed && group.id !== "overview" && (
                            <h2 className="admin-nav-group-label">{group.label}</h2>
                        )}

                        {group.items.map((item) => (
                            <motion.div
                                key={item.id}
                                className="admin-nav-item-wrapper"
                                variants={itemVariants}
                            >
                                {renderNavigationItem(item)}
                            </motion.div>
                        ))}
                    </motion.div>
                ))}
            </motion.nav>
        </motion.aside>
    );
}
