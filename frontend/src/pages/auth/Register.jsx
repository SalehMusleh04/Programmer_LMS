import { useState, useEffect } from "react";
import { useDispatch, useSelector } from "react-redux";
import { useNavigate, Link } from "react-router-dom";
import { register, clearError } from "../../store/authSlice";
import redirectByRole from "../../utils/redirectByRole";
import "../../style/auth.css";

export default function Register() {
  const [form, setForm] = useState({
    name: "", email: "", phone: "", password: "", password_confirmation: "",
    role: "student", specialization: "", experience_years: "", github_url: "", portfolio_url: "",
  });
  const [cv, setCv] = useState(null);
  const dispatch = useDispatch();
  const navigate = useNavigate();
  const { loading, error } = useSelector((state) => state.auth);

  useEffect(() => {
    dispatch(clearError());
  }, [dispatch]);

  const handleChange = (e) => setForm({ ...form, [e.target.name]: e.target.value });

  const handleSubmit = async (e) => {
    e.preventDefault();
    const data = new FormData();
    Object.entries(form).forEach(([key, value]) => {
      if (value) data.append(key, value);
    });
    if (form.role === "instructor" && cv) data.append("cv_file", cv);

    const result = await dispatch(register(data));
    if (register.fulfilled.match(result)) {
      navigate(redirectByRole(result.payload.user));
    }
  };

  const fieldError = (name) => error?.errors?.[name] && (
    <small style={{ color: "red" }}>{error.errors[name][0]}</small>
  );

  return (
    <div className="auth-page">
    <form className="auth-card" onSubmit={handleSubmit}>
      <h2>Register</h2>

      <input name="name" placeholder="Name" value={form.name} onChange={handleChange} />
      {fieldError("name")}
      <input name="email" type="email" placeholder="Email" value={form.email} onChange={handleChange} />
      {fieldError("email")}
      <input name="phone" placeholder="Phone" value={form.phone} onChange={handleChange} />
      {fieldError("phone")}
      <input name="password" type="password" placeholder="Password" value={form.password} onChange={handleChange} />
      {fieldError("password")}
      <input name="password_confirmation" type="password" placeholder="Confirm password" value={form.password_confirmation} onChange={handleChange} />

      <select name="role" value={form.role} onChange={handleChange}>
        <option value="student">Student</option>
        <option value="instructor">Instructor</option>
      </select>

      {form.role === "instructor" && (
        <>
          <input name="specialization" placeholder="Specialization" value={form.specialization} onChange={handleChange} />
          {fieldError("specialization")}
          <input name="experience_years" type="number" placeholder="Years of experience" value={form.experience_years} onChange={handleChange} />
          {fieldError("experience_years")}
          <input name="github_url" placeholder="GitHub URL" value={form.github_url} onChange={handleChange} />
          {fieldError("github_url")}
          <input name="portfolio_url" placeholder="Portfolio URL" value={form.portfolio_url} onChange={handleChange} />
          {fieldError("portfolio_url")}
          <input type="file" accept="application/pdf" onChange={(e) => setCv(e.target.files[0])} />
          {fieldError("cv_file")}
        </>
      )}

      <button disabled={loading}>{loading ? "Loading..." : "Register"}</button>
      <p>Have an account? <Link to="/login">Login</Link></p>
    </form>
    </div>
  );
}