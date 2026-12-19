import { flushSync } from "react-dom";
import { useState } from "react";
import { useSelector } from "react-redux";
import { MotionConfig } from "motion/react";
import { AdminThemeContext } from "./AdminThemeContext";
import useMediaQuery from "../hooks/useMediaQuery";

const defaults = { appearance: "light", density: "comfortable", collapsed: false, reducedMotion: false };

function readPreferences(key) {
    try {
        const saved = JSON.parse(localStorage.getItem(key) ?? "{}") ?? {};
        return {
            appearance: ["light", "dark", "system"].includes(saved.appearance) ? saved.appearance : defaults.appearance,
            density: saved.density === "compact" ? "compact" : defaults.density,
            collapsed: saved.collapsed === true,
            reducedMotion: saved.reducedMotion === true,
        };
    } catch {
        return defaults;
    }
}

function AccountWorkspace({ children, storageKey }) {
    const [preferences, setPreferences] = useState(() => readPreferences(storageKey));
    const systemDark = useMediaQuery("(prefers-color-scheme: dark)");
    const systemReduced = useMediaQuery("(prefers-reduced-motion: reduce)");
    const theme = preferences.appearance === "system" ? (systemDark ? "dark" : "light") : preferences.appearance;
    const reducedMotion = systemReduced || preferences.reducedMotion;

    function updatePreference(name, value) {
        const next = { ...preferences, [name]: value };
        setPreferences(next);
        if (storageKey) {
            try { localStorage.setItem(storageKey, JSON.stringify(next)); }
            catch { /* Preferences remain available for the current session. */ }
        }
    }

    function toggleTheme(event) {
        const nextTheme = theme === "light" ? "dark" : "light";

        const updateTheme = () => updatePreference("appearance", nextTheme);

        const root = event?.currentTarget?.closest(".admin-root");

        const prefersReducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

        if (!root || !document.startViewTransition || reducedMotion || prefersReducedMotion) {
            updateTheme();
            return;
        }

        const button = event.currentTarget.getBoundingClientRect();

        const x = button.left + button.width / 2;
        const y = button.top + button.height / 2;

        const bounds = root.getBoundingClientRect();

        const radius = Math.hypot(
            Math.max(x - bounds.left, bounds.right - x),
            Math.max(y - bounds.top, bounds.bottom - y),
        );

        const transition = document.startViewTransition(() => {
            flushSync(updateTheme);
        });

        transition.ready
            .then(() => {
                document.documentElement.animate(
                    {
                        clipPath: [
                            `circle(0px at ${x - bounds.left}px ${y - bounds.top}px)`,
                            `circle(${radius}px at ${x - bounds.left}px ${y - bounds.top}px)`,
                        ],
                    },
                    {
                        duration: 450,
                        easing: "ease-in-out",
                        pseudoElement: "::view-transition-new(admin-theme)",
                    },
                );
            })
            .catch(() => {
                // The theme still updates if the animation is skipped.
            });
    }

    return <AdminThemeContext.Provider value={{ theme, toggleTheme, preferences, updatePreference, reducedMotion }}>
        <MotionConfig reducedMotion={reducedMotion ? "always" : "never"}>
            <div className="admin-root" data-admin-theme={theme} data-table-density={preferences.density}
                data-reduced-motion={reducedMotion || undefined}>
                {children}
            </div>
        </MotionConfig>
    </AdminThemeContext.Provider>;
}

export function AdminThemeProvider({ children }) {
    const id = useSelector((state) => state.auth.user?.role === "admin" ? state.auth.user.id : null);
    const key = id == null ? null : "athar-admin-workspace:" + id;
    return <AccountWorkspace key={key ?? "guest"} storageKey={key}>{children}</AccountWorkspace>;
}
