import { useEffect, useState } from "react";
import { useDispatch, useSelector } from "react-redux";
import { Link, useNavigate } from "react-router-dom";
import { ArrowRight, BookOpen, ChartNoAxesCombined, ClipboardCheck, Eye, EyeOff, GraduationCap, LockKeyhole, Mail, Sparkles } from "lucide-react";
import { login, clearError } from "../../store/authSlice";
import redirectByRole from "../../utils/redirectByRole";
import { AdminThemeProvider } from "../../features/admin/context/AdminThemeProvider";
import ThemeToggle from "../../features/admin/components/ThemeToggle";
import BrandLogo from "../../features/admin/components/BrandLogo";
import { Button } from "../../features/admin/components/ui/Button";
import { Input } from "../../features/admin/components/ui/Input";
import { Label } from "../../features/admin/components/ui/Label";
import { Spinner } from "../../features/admin/components/ui/Spinner";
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

export default function Login() {
  const [form, setForm] = useState({ email: "", password: "" });
  const [showPassword, setShowPassword] = useState(false);
  const dispatch = useDispatch();
  const navigate = useNavigate();
  const { loading, error } = useSelector((state) => state.auth);

  useEffect(() => { dispatch(clearError()); }, [dispatch]);

  const handleSubmit = async (event) => {
    event.preventDefault();
    const result = await dispatch(login({ email: form.email.trim(), password: form.password }));
    if (login.fulfilled.match(result)) navigate(redirectByRole(result.payload.user));
  };

  return <AdminThemeProvider><main className="admin-login-page member-login-page">
    <header className="admin-login-header"><Link to="/" aria-label="Athar home"><BrandLogo className="admin-login-logo" /></Link><ThemeToggle /></header>
    <div className="admin-login-layout">
      <section className="admin-login-panel"><div className="admin-login-panel-heading"><div className="admin-login-shield"><Sparkles aria-hidden="true" /></div><h2>Your learning journey.</h2><p>Build skills for what comes next.</p></div><div className="admin-login-divider" aria-hidden="true" /><ul className="admin-login-features">{features.map(({ icon: Icon, label }) => <li key={label}><div className="admin-login-feature-icon"><Icon aria-hidden="true" /></div><span>{label}</span></li>)}</ul><footer className="admin-login-panel-footer"><span aria-hidden="true" />Learning workspace</footer></section>
      <section className="admin-login-form-section"><div className="admin-login-form-container"><h1>Sign in</h1><p className="admin-login-description">Enter your credentials to continue your learning journey.</p>
        <form className="admin-login-form" onSubmit={handleSubmit} aria-busy={loading}>
          {error && <p className="member-login-error" role="alert">{error.message || "Unable to sign in. Please try again."}</p>}
          <div className="adm:flex adm:flex-col adm:gap-2"><Label htmlFor="member-email" className="adm:text-[13px]">Email address</Label><div className="adm:relative"><Mail size={18} aria-hidden="true" className="adm:pointer-events-none adm:absolute adm:top-1/2 adm:left-3 adm:-translate-y-1/2 adm:text-[var(--adm-muted)]" /><Input id="member-email" type="email" name="email" autoComplete="username" placeholder="you@example.com" className="adm:h-12 adm:pl-10" value={form.email} onChange={(event) => setForm({ ...form, email: event.target.value })} disabled={loading} required /></div></div>
          <div className="adm:flex adm:flex-col adm:gap-2"><Label htmlFor="member-password" className="adm:text-[13px]">Password</Label><div className="adm:relative"><LockKeyhole size={18} aria-hidden="true" className="adm:pointer-events-none adm:absolute adm:top-1/2 adm:left-3 adm:-translate-y-1/2 adm:text-[var(--adm-muted)]" /><Input id="member-password" type={showPassword ? "text" : "password"} name="password" autoComplete="current-password" placeholder="Enter your password" className="adm:h-12 adm:pr-12 adm:pl-10" value={form.password} onChange={(event) => setForm({ ...form, password: event.target.value })} disabled={loading} required /><button type="button" onClick={() => setShowPassword((value) => !value)} aria-label={showPassword ? "Hide password" : "Show password"} className="adm:absolute adm:top-1/2 adm:right-2 adm:flex adm:size-8 adm:-translate-y-1/2 adm:items-center adm:justify-center adm:border-0 adm:bg-transparent adm:text-[var(--adm-muted)]">{showPassword ? <EyeOff size={18} /> : <Eye size={18} />}</button></div></div>
          <Button type="submit" size="lg" disabled={loading} className="admin-sign-in-button"><span className="admin-sign-in-icon">{loading ? <Spinner aria-hidden="true" /> : <ArrowRight size={18} aria-hidden="true" />}</span><span className="admin-sign-in-label">{loading ? "Signing in..." : "Sign in"}</span></Button>
        </form><p className="member-login-register">No account? <Link to="/register">Create an account</Link></p>
      </div></section>
    </div>
  </main></AdminThemeProvider>;
}
