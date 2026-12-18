import useAdminTheme from "../hooks/useAdminTheme";

import logoDark from "../assets/branding/athar-logo-dark.svg";
import logoWhite from "../assets/branding/athar-logo-white.svg";
import mergedDark from "../assets/branding/athar-logo-merged-dark.svg";
import mergedWhite from "../assets/branding/athar-logo-merged-white.svg";

export default function BrandLogo({ collapsed = false, className = "" }) {
    const { theme } = useAdminTheme();

    const isDark = theme === "dark";

    const logo = collapsed ? (isDark ? logoWhite : logoDark) : isDark ? mergedWhite : mergedDark;

    return (
        <img
            src={logo}
            alt="Athar"
            className={`admin-brand-logo ${
                collapsed ? "admin-brand-collapsed" : "admin-brand-expanded"
            } ${className}`.trim()}
        />
    );
}
