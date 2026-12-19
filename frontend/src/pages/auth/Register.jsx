import { useEffect, useState } from "react";
import { useDispatch, useSelector } from "react-redux";
import { Link, useNavigate } from "react-router-dom";
import { ArrowRight, Eye, EyeOff } from "lucide-react";
import { register, clearError } from "../../store/authSlice";
import redirectByRole from "../../utils/redirectByRole";
import { Button } from "../../features/admin/components/ui/Button";
import { Input } from "../../features/admin/components/ui/Input";
import { Label } from "../../features/admin/components/ui/Label";
import { Spinner } from "../../features/admin/components/ui/Spinner";
import MemberAuthLayout from "./MemberAuthLayout";

function Field({ label, name, error, ...props }) {
  return <div className="member-register-field"><Label htmlFor={`register-${name}`}>{label}</Label><Input id={`register-${name}`} name={name} aria-invalid={Boolean(error)} aria-describedby={error ? `register-${name}-error` : undefined} {...props} />{error && <small id={`register-${name}-error`} className="member-register-field-error" role="alert">{error}</small>}</div>;
}

export default function Register() {
  const [form, setForm] = useState({ name: "", email: "", phone: "", password: "", password_confirmation: "", role: "student", specialization: "", experience_years: "", github_url: "", portfolio_url: "" });
  const [cv, setCv] = useState(null);
  const [showPassword, setShowPassword] = useState(false);
  const dispatch = useDispatch();
  const navigate = useNavigate();
  const { loading, error } = useSelector((state) => state.auth);

  useEffect(() => { dispatch(clearError()); }, [dispatch]);

  const handleChange = (event) => setForm((current) => ({ ...current, [event.target.name]: event.target.value }));
  const errorFor = (name) => error?.errors?.[name]?.[0];

  const handleSubmit = async (event) => {
    event.preventDefault();
    const data = new FormData();
    const instructorFields = ["specialization", "experience_years", "github_url", "portfolio_url"];
    Object.entries(form).forEach(([key, value]) => {
      if (value && (form.role === "instructor" || !instructorFields.includes(key))) data.append(key, value);
    });
    if (form.role === "instructor" && cv) data.append("cv_file", cv);
    const result = await dispatch(register(data));
    if (register.fulfilled.match(result)) navigate(redirectByRole(result.payload.user));
  };

  return <MemberAuthLayout><h1>Create your account</h1><p className="admin-login-description">Join Athar and start your learning journey.</p>
    <form className="admin-login-form member-register-form" onSubmit={handleSubmit} aria-busy={loading}>
      {error?.message && <p className="member-login-error" role="alert">{error.message}</p>}
      <Field label="Full name" name="name" autoComplete="name" placeholder="Your name" value={form.name} onChange={handleChange} error={errorFor("name")} disabled={loading} required />
      <Field label="Email address" name="email" type="email" autoComplete="email" placeholder="you@example.com" value={form.email} onChange={handleChange} error={errorFor("email")} disabled={loading} required />
      <Field label="Phone number (optional)" name="phone" type="tel" autoComplete="tel" placeholder="Phone number" value={form.phone} onChange={handleChange} error={errorFor("phone")} disabled={loading} />
      <div className="member-register-field"><Label htmlFor="register-password">Password</Label><div className="member-register-password"><Input id="register-password" name="password" type={showPassword ? "text" : "password"} autoComplete="new-password" placeholder="At least 8 characters" value={form.password} onChange={handleChange} aria-invalid={Boolean(errorFor("password"))} aria-describedby={errorFor("password") ? "register-password-error" : undefined} disabled={loading} minLength={8} required /><button type="button" className="member-register-visibility" onClick={() => setShowPassword((value) => !value)} aria-label={showPassword ? "Hide password" : "Show password"}>{showPassword ? <EyeOff size={18} /> : <Eye size={18} />}</button></div>{errorFor("password") && <small id="register-password-error" className="member-register-field-error" role="alert">{errorFor("password")}</small>}</div>
      <Field label="Confirm password" name="password_confirmation" type={showPassword ? "text" : "password"} autoComplete="new-password" placeholder="Confirm your password" value={form.password_confirmation} onChange={handleChange} error={errorFor("password_confirmation")} disabled={loading} required />
      <div className="member-register-field"><Label htmlFor="register-role">Account type</Label><select id="register-role" name="role" className="member-register-select" value={form.role} onChange={handleChange} disabled={loading}><option value="student">Student</option><option value="instructor">Instructor</option></select>{errorFor("role") && <small className="member-register-field-error" role="alert">{errorFor("role")}</small>}</div>
      {form.role === "instructor" && <>
        <Field label="Specialization" name="specialization" placeholder="Your specialization" value={form.specialization} onChange={handleChange} error={errorFor("specialization")} disabled={loading} required />
        <Field label="Years of experience" name="experience_years" type="number" min="0" placeholder="Years of experience" value={form.experience_years} onChange={handleChange} error={errorFor("experience_years")} disabled={loading} required />
        <Field label="GitHub profile" name="github_url" type="url" placeholder="https://github.com/username" value={form.github_url} onChange={handleChange} error={errorFor("github_url")} disabled={loading} required />
        <Field label="Portfolio URL (optional)" name="portfolio_url" type="url" placeholder="https://example.com" value={form.portfolio_url} onChange={handleChange} error={errorFor("portfolio_url")} disabled={loading} />
        <div className="member-register-field"><Label htmlFor="register-cv">CV (PDF)</Label><Input id="register-cv" type="file" accept="application/pdf" onChange={(event) => setCv(event.target.files[0] || null)} aria-invalid={Boolean(errorFor("cv_file"))} aria-describedby={errorFor("cv_file") ? "register-cv-error" : undefined} disabled={loading} required />{errorFor("cv_file") && <small id="register-cv-error" className="member-register-field-error" role="alert">{errorFor("cv_file")}</small>}</div>
      </>}
      <Button type="submit" size="lg" disabled={loading} className="admin-sign-in-button"><span className="admin-sign-in-icon">{loading ? <Spinner aria-hidden="true" /> : <ArrowRight size={18} aria-hidden="true" />}</span><span className="admin-sign-in-label">{loading ? "Creating account..." : "Create account"}</span></Button>
    </form><p className="member-login-register">Already have an account? <Link to="/login">Sign in</Link></p>
  </MemberAuthLayout>;
}
