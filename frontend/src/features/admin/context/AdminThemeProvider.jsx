import { useState } from "react";
import { AdminThemeContext } from "./AdminThemeContext";
import { flushSync } from "react-dom";

const STORAGE_KEY = "programmer-lms-admin-theme";

function getInitialTheme() {
    try {
        const savedTheme = localStorage.getItem(STORAGE_KEY);

        if (savedTheme === "light" || savedTheme === "dark") {
            return savedTheme;
        }
    } catch {
        // Storage may be unavailable.
    }

    return "light";
}

export function AdminThemeProvider({ children }) {
    const [theme, setTheme] = useState(getInitialTheme);

    function toggleTheme(event) {
        const nextTheme = theme === "light" ? "dark" : "light";

        function updateTheme() {
            setTheme(nextTheme);

            try {
                localStorage.setItem(STORAGE_KEY, nextTheme);
            } catch {
                // Theme remains usable without persistent storage.
            }
        }

        const root = event?.currentTarget?.closest(".admin-root");

        const prefersReducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

        if (!root || !document.startViewTransition || prefersReducedMotion) {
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

    return (
        <AdminThemeContext.Provider value={{ theme, toggleTheme }}>
            <div
                className="admin-root"
                data-admin-theme={theme}
            >
                {children}
            </div>
        </AdminThemeContext.Provider>
    );
}
