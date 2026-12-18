import { Moon, Sun } from "lucide-react";
import useAdminTheme from "../hooks/useAdminTheme";

export default function ThemeToggle() {
    const { theme, toggleTheme } = useAdminTheme();
    const isDark = theme === "dark";

    return (
        <button
            type="button"
            onClick={toggleTheme}
            aria-label={isDark ? "Switch to light mode" : "Switch to dark mode"}
            className="
                adm:inline-flex
                adm:h-10
                adm:w-10
                adm:items-center
                adm:justify-center
                adm:rounded-full
                adm:border
                adm:border-solid
                adm:border-[var(--adm-border)]
                adm:bg-[var(--adm-surface)]
                adm:text-[var(--adm-foreground)]
                adm:transition-colors
            "
        >
            {isDark ? <Sun size={20} /> : <Moon size={20} />}
        </button>
    );
}
