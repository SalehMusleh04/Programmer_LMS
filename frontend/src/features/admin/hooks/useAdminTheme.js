import { useContext } from "react";
import { AdminThemeContext } from "../context/AdminThemeContext";

export default function useAdminTheme() {
    const context = useContext(AdminThemeContext);

    if (!context) {
        throw new Error("useAdminTheme must be used within AdminThemeProvider");
    }

    return context;
}
