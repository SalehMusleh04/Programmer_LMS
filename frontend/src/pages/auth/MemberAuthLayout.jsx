import { Link } from "react-router-dom";
import { BookOpen, ChartNoAxesCombined, ClipboardCheck, GraduationCap, Sparkles } from "lucide-react";
import { AdminThemeProvider } from "../../features/admin/context/AdminThemeProvider";
import ThemeToggle from "../../features/admin/components/ThemeToggle";
import BrandLogo from "../../features/admin/components/BrandLogo";
import "@fontsource/inter/latin-400.css";
import "@fontsource/inter/latin-500.css";
import "@fontsource/inter/latin-600.css";
import "@fontsource/inter/latin-700.css";
import "@fontsource/plus-jakarta-sans/latin-600.css";
import "@fontsource/plus-jakarta-sans/latin-700.css";
import "../../features/admin/styles/tailwind.css";
import "../../features/admin/styles/admin.css";
import "../../features/admin/styles/admin-login.css";
import "../../style/member-login.css";

const features = [
  { icon: BookOpen, label: "Learn from expert instructors" },
  { icon: ChartNoAxesCombined, label: "Track your progress" },
  { icon: ClipboardCheck, label: "Practice with quizzes and projects" },
  { icon: GraduationCap, label: "Earn certificates" },
];

export default function MemberAuthLayout({ children }) {
  return <AdminThemeProvider><main className="admin-login-page member-login-page">
    <header className="admin-login-header"><Link to="/" aria-label="Athar home"><BrandLogo className="admin-login-logo" /></Link><ThemeToggle /></header>
    <div className="admin-login-layout">
      <section className="admin-login-panel"><div className="admin-login-panel-heading"><div className="admin-login-shield"><Sparkles aria-hidden="true" /></div><h2>Your learning journey.</h2><p>Build skills for what comes next.</p></div><div className="admin-login-divider" aria-hidden="true" /><ul className="admin-login-features">{features.map(({ icon: Icon, label }) => <li key={label}><div className="admin-login-feature-icon"><Icon aria-hidden="true" /></div><span>{label}</span></li>)}</ul><footer className="admin-login-panel-footer"><span aria-hidden="true" />Learning workspace</footer></section>
      <section className="admin-login-form-section"><div className="admin-login-form-container">{children}</div></section>
    </div>
  </main></AdminThemeProvider>;
}
