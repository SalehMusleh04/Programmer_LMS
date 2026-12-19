import { useEffect, useRef, useState } from "react";
import { useDispatch } from "react-redux";
import { Outlet, useNavigate } from "react-router-dom";
import { logout } from "../../../store/authSlice";
import { AdminThemeProvider } from "../../admin/context/AdminThemeProvider";
import useMediaQuery from "../../admin/hooks/useMediaQuery";
import InstructorHeader from "./InstructorHeader";
import InstructorSidebar from "./InstructorSidebar";
import InstructorMobileMenu from "./InstructorMobileMenu";
import InstructorBreadcrumbs from "./InstructorBreadcrumbs";
import "@fontsource/inter/latin-400.css";
import "@fontsource/inter/latin-500.css";
import "@fontsource/inter/latin-600.css";
import "@fontsource/inter/latin-700.css";
import "@fontsource/plus-jakarta-sans/latin-600.css";
import "@fontsource/plus-jakarta-sans/latin-700.css";
import "../../admin/styles/tailwind.css";
import "../../admin/styles/admin.css";
import "../../admin/styles/admin-layout.css";
import "../styles/instructor.css";
import "../styles/instructor-admin.css";

const STORAGE_KEY = "athar-instructor-sidebar-collapsed";

function InstructorDashboard() {
  const [desktopCollapsed, setDesktopCollapsed] = useState(() => {
    try { return localStorage.getItem(STORAGE_KEY) === "true"; } catch { return false; }
  });
  const [drawerOpen, setDrawerOpen] = useState(false);
  const [isLoggingOut, setIsLoggingOut] = useState(false);
  const logoutLock = useRef(false);
  const menuButtonRef = useRef(null);
  const sidebarToggleRef = useRef(null);
  const isMobile = useMediaQuery("(max-width: 767px)");
  const isCompact = useMediaQuery("(max-width: 1023px)");
  const collapsed = isCompact || desktopCollapsed;
  const dispatch = useDispatch();
  const navigate = useNavigate();

  useEffect(() => {
    const media = window.matchMedia("(min-width: 1024px)");
    const handleChange = (event) => { if (event.matches) setDrawerOpen(false); };
    media.addEventListener("change", handleChange);
    return () => media.removeEventListener("change", handleChange);
  }, []);

  function toggleSidebar() {
    if (isCompact) { setDrawerOpen(true); return; }
    const next = !desktopCollapsed;
    setDesktopCollapsed(next);
    try { localStorage.setItem(STORAGE_KEY, String(next)); } catch { return; }
  }

  async function handleLogout() {
    if (logoutLock.current) return;
    logoutLock.current = true;
    setIsLoggingOut(true);
    try { await dispatch(logout()).unwrap(); }
    catch { window.alert("You have been signed out locally, but server logout could not be confirmed."); }
    finally { logoutLock.current = false; setIsLoggingOut(false); navigate("/login", { replace: true }); }
  }

  return <div className="admin-layout instructor-dashboard" data-collapsed={collapsed}>
    <InstructorHeader collapsed={collapsed} isMobile={isMobile} drawerOpen={isCompact && drawerOpen} onOpenMenu={() => setDrawerOpen(true)} menuButtonRef={menuButtonRef} onLogout={handleLogout} isLoggingOut={isLoggingOut} />
    {!isMobile && <InstructorSidebar collapsed={collapsed} onToggle={toggleSidebar} toggleRef={sidebarToggleRef} onLogout={handleLogout} isLoggingOut={isLoggingOut} />}
    <main id="instructor-main-content" className="admin-main-content"><InstructorBreadcrumbs /><Outlet /></main>
    <InstructorMobileMenu open={isCompact && drawerOpen} onOpenChange={setDrawerOpen} onLogout={handleLogout} isLoggingOut={isLoggingOut} returnFocusRef={isMobile ? menuButtonRef : sidebarToggleRef} />
  </div>;
}

export default function InstructorLayout() {
  return <AdminThemeProvider><InstructorDashboard /></AdminThemeProvider>;
}
