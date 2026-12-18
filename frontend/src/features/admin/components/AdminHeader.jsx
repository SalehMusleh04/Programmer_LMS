import { Menu } from "lucide-react";
import { motion, useReducedMotion } from "motion/react";

import BrandLogo from "./BrandLogo";
import ThemeToggle from "./ThemeToggle";
import AdminProfileMenu from "./AdminProfileMenu";

export default function AdminHeader({
    collapsed,
    isMobile,
    drawerOpen,
    onOpenMenu,
    menuButtonRef,
    onLogout,
    isLoggingOut,
}) {
    const reducedMotion = useReducedMotion();

    return (
        <motion.header
            className="admin-header"
            initial={reducedMotion ? false : { opacity: 0, y: -10 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{
                duration: reducedMotion ? 0 : 0.4,
                ease: "easeOut",
            }}
        >
            <div className="admin-header-brand">
                {isMobile && (
                    <button
                        ref={menuButtonRef}
                        type="button"
                        className="admin-mobile-menu-trigger"
                        onClick={onOpenMenu}
                        aria-label="Open navigation"
                        aria-haspopup="dialog"
                        aria-expanded={drawerOpen}
                    >
                        <Menu
                            size={22}
                            aria-hidden="true"
                        />
                    </button>
                )}

                <BrandLogo collapsed={!isMobile && collapsed} />
            </div>

            <div className="admin-header-actions">
                <div className="admin-header-theme">
                    <ThemeToggle />
                </div>

                <AdminProfileMenu
                    onLogout={onLogout}
                    isLoggingOut={isLoggingOut}
                />
            </div>
        </motion.header>
    );
}
