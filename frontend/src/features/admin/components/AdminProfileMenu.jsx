import { useEffect, useId, useRef, useState } from "react";
import { useSelector } from "react-redux";
import { useNavigate } from "react-router-dom";
import { avatarSource } from "../services/usersApi";

import { ChevronDown, ChevronRight, UserRound, LogOut, LoaderCircle } from "lucide-react";

import { AnimatePresence, motion, useReducedMotion } from "motion/react";

import "../styles/admin-profile-menu.css";

export default function AdminProfileMenu({ onLogout, isLoggingOut }) {
    const user = useSelector((state) => state.auth.user);

    const navigate = useNavigate();
    const profileRef = useRef(null);
    const avatar = avatarSource(user?.avatar_url);
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState(null);

    const wrapperRef = useRef(null);
    const triggerRef = useRef(null);
    const logoutRef = useRef(null);

    const menuId = useId();
    const reducedMotion = useReducedMotion();

    const name = user?.name?.trim() || "Administrator";
    const email = user?.email || "";

    const initials = name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word.charAt(0).toUpperCase())
        .join("");

    function closeMenu(restoreFocus = false) {
        setOpen(false);
        setActive(null);

        if (restoreFocus) {
            triggerRef.current?.focus();
        }
    }

    useEffect(() => {
        if (!open) return;

        function handleOutsideClick(event) {
            if (!wrapperRef.current?.contains(event.target)) {
                setOpen(false);
                setActive(null);
            }
        }

        document.addEventListener("pointerdown", handleOutsideClick);

        return () => {
            document.removeEventListener("pointerdown", handleOutsideClick);
        };
    }, [open]);

    useEffect(() => {
        if (open) {
            profileRef.current?.focus();
        }
    }, [open]);

    function handleKeyDown(event) {
        if (event.key === "Escape" && open) {
            event.preventDefault();
            closeMenu(true);
        }

        if (["ArrowDown", "ArrowUp", "Home", "End"].includes(event.key)) {
            event.preventDefault();

            if (!open) {
                setOpen(true);
            } else {
                const target = event.key === 'Home' ? profileRef : event.key === 'End' ? logoutRef :
                    document.activeElement === profileRef.current ? logoutRef : profileRef;
                target.current?.focus();
            }
        }
    }

    const dropdownTransition = reducedMotion
        ? { duration: 0 }
        : {
              type: "spring",
              stiffness: 420,
              damping: 30,
          };

    return (
        <div
            ref={wrapperRef}
            className="admin-profile-menu"
            onKeyDown={handleKeyDown}
            onBlur={(event) => {
                if (!event.currentTarget.contains(event.relatedTarget)) {
                    closeMenu();
                }
            }}
        >
            <motion.button
                ref={triggerRef}
                type="button"
                className="admin-profile-trigger"
                aria-label={`Account menu for ${name}`}
                aria-haspopup="menu"
                aria-expanded={open}
                aria-controls={open ? menuId : undefined}
                whileTap={reducedMotion ? undefined : { scale: 0.97 }}
                onClick={() => {
                    if (open) {
                        closeMenu(true);
                    } else {
                        setOpen(true);
                    }
                }}
            >
                <span
                    className="admin-profile-avatar"
                    aria-hidden="true"
                >
                    {avatar ? <img src={avatar} alt="" /> : initials}
                </span>

                <span className="admin-profile-trigger-info">
                    <span className="admin-profile-name">{name}</span>

                    <span className="admin-profile-role">Administrator</span>
                </span>

                <motion.span
                    className="admin-profile-chevron"
                    animate={{ rotate: open ? 180 : 0 }}
                    transition={{
                        duration: reducedMotion ? 0 : 0.15,
                    }}
                >
                    <ChevronDown
                        size={16}
                        aria-hidden="true"
                    />
                </motion.span>
            </motion.button>

            <AnimatePresence>
                {open && (
                    <motion.div
                        className="admin-profile-dropdown"
                        initial={
                            reducedMotion
                                ? false
                                : {
                                      opacity: 0,
                                      y: -6,
                                      scale: 0.97,
                                  }
                        }
                        animate={{
                            opacity: 1,
                            y: 0,
                            scale: 1,
                        }}
                        exit={
                            reducedMotion
                                ? { opacity: 0 }
                                : {
                                      opacity: 0,
                                      y: -6,
                                      scale: 0.97,
                                  }
                        }
                        transition={dropdownTransition}
                    >
                        <div className="admin-profile-summary">
                            <span
                                className="admin-profile-avatar admin-profile-avatar-large"
                                aria-hidden="true"
                            >
                                {avatar ? <img src={avatar} alt="" /> : initials}
                            </span>

                            <div className="admin-profile-summary-info">
                                <p className="admin-profile-name">{name}</p>

                                <p className="admin-profile-email">{email}</p>

                                <span className="admin-profile-role">Administrator</span>
                            </div>
                        </div>

                        <div
                            id={menuId}
                            role="menu"
                            aria-label="Account"
                            className="admin-profile-actions"
                            onPointerLeave={() => setActive(null)}
                        >
                            <button
                                ref={profileRef} type="button" role="menuitem" className="admin-profile-item" onClick={() => { closeMenu(); navigate("/admin/profile"); }}
                            >
                                <UserRound
                                    size={16}
                                    aria-hidden="true"
                                />

                                <span>My Profile</span>

                                <ChevronRight
                                    size={14}
                                    aria-hidden="true"
                                />
                            </button>

                            <div
                                role="separator"
                                className="admin-profile-divider"
                            />

                            <button
                                ref={logoutRef}
                                type="button"
                                role="menuitem"
                                className="admin-profile-item admin-profile-logout"
                                disabled={isLoggingOut}
                                aria-busy={isLoggingOut}
                                onPointerEnter={() => setActive("logout")}
                                onFocus={() => setActive("logout")}
                                onBlur={() => setActive(null)}
                                onClick={onLogout}
                            >
                                {active === "logout" && (
                                    <motion.span
                                        layoutId={`${menuId}-highlight`}
                                        className="admin-profile-highlight"
                                        transition={
                                            reducedMotion
                                                ? { duration: 0 }
                                                : {
                                                      type: "spring",
                                                      stiffness: 500,
                                                      damping: 38,
                                                  }
                                        }
                                    />
                                )}

                                {isLoggingOut ? (
                                    <LoaderCircle
                                        size={16}
                                        className="admin-nav-spinner"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <LogOut
                                        size={16}
                                        aria-hidden="true"
                                    />
                                )}

                                <span>{isLoggingOut ? "Signing out..." : "Logout"}</span>
                            </button>
                        </div>

                        <p className="admin-profile-keyboard-hint">Esc to close</p>
                    </motion.div>
                )}
            </AnimatePresence>
        </div>
    );
}
