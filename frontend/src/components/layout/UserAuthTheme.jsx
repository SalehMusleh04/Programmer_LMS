import { AdminThemeProvider } from "../../features/admin/context/AdminThemeProvider";
import ThemeToggle from "../../features/admin/components/ThemeToggle";
import "../../features/admin/styles/tailwind.css";
import "../../features/admin/styles/admin.css";
import "../../style/member-login.css";

export default function UserAuthTheme({ children }) {
  return <AdminThemeProvider><div className="user-auth-theme"><div className="user-auth-theme-toggle"><ThemeToggle /></div>{children}</div></AdminThemeProvider>;
}
