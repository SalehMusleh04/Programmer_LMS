import { Outlet } from "react-router-dom";
import Navbar from "./Navbar";
import Footer from "./Footer";
import { AdminThemeProvider } from "../../features/admin/context/AdminThemeProvider";
import "../../features/admin/styles/tailwind.css";
import "../../features/admin/styles/admin.css";
import "../../style/theme.css";
import "../../style/coursiva.css";

// Every public / student page is rendered inside this layout (navbar + footer)
export default function MainLayout() {
  return (
    <AdminThemeProvider><div className="site">
      <Navbar />
      <main className="site-main">
        <Outlet />
      </main>
      <Footer />
    </div></AdminThemeProvider>
  );
}
