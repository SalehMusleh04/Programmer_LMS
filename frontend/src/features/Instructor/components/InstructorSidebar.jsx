import { useId } from "react";
import { NavLink } from "react-router-dom";

import { PanelLeftClose, PanelLeftOpen, LoaderCircle, X } from "lucide-react";

import { motion, useReducedMotion } from "motion/react";

import { instructorNavigation } from "./instructorNavigation";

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

export default function InstructorSidebar({
    collapsed = false,
    drawer = false,
    onToggle,
    onNavigate,
    onLogout,
    isLoggingOut = false,
    toggleRef,
}) {
    const prefersReducedMotion = useReducedMotion();

    const reducedMotion = prefersReducedMotion || drawer;

    const navigationId = useId();

    const overviewGroup = instructorNavigation.find((group) => group.id === "overview");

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
                    onClick={onLogout}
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
                onClick={onNavigate}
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
            data-collapsed={collapsed}
            variants={reducedMotion ? undefined : sidebarVariants}
            initial={reducedMotion ? false : "hidden"}
            animate={reducedMotion ? undefined : "visible"}
        >
            <div className="admin-sidebar-toolbar">
                {!collapsed && <h2 className="admin-nav-group-label">{overviewGroup?.label}</h2>}

                <button
                    ref={toggleRef}
                    type="button"
                    className="admin-sidebar-toggle"
                    onClick={onToggle}
                    aria-label={
                        drawer
                            ? "Close navigation"
                            : collapsed
                              ? "Expand sidebar"
                              : "Collapse sidebar"
                    }
                    aria-expanded={drawer ? undefined : !collapsed}
                    aria-controls={navigationId}
                    title={
                        drawer
                            ? "Close navigation"
                            : collapsed
                              ? "Expand sidebar"
                              : "Collapse sidebar"
                    }
                >
                    {drawer ? (
                        <X
                            size={20}
                            aria-hidden="true"
                        />
                    ) : collapsed ? (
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
                id={navigationId}
                className="admin-sidebar-nav"
                aria-label="Instructor navigation"
                variants={reducedMotion ? undefined : navigationVariants}
            >
                {instructorNavigation.map((group) => (
                    <motion.div
                        key={group.id}
                        className="admin-nav-group"
                        variants={reducedMotion ? undefined : groupVariants}
                    >
                        {!collapsed && group.id !== "overview" && (
                            <h2 className="admin-nav-group-label">{group.label}</h2>
                        )}

                        {group.items.map((item) => (
                            <motion.div
                                key={item.id}
                                className="admin-nav-item-wrapper"
                                variants={reducedMotion ? undefined : itemVariants}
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
