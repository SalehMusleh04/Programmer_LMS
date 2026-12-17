import { useState, useEffect } from "react";
import { useDispatch, useSelector } from "react-redux";
import { useNavigate, Link } from "react-router-dom";
import { login, adminLogin, clearError } from "../../store/authSlice";
import redirectByRole from "../../utils/redirectByRole";
import "../../style/auth.css";

export default function Login({ isAdmin = false }) {
  const [form, setForm] = useState({ email: "", password: "" });
  const dispatch = useDispatch();
  const navigate = useNavigate();
  const { loading, error } = useSelector((state) => state.auth);

  useEffect(() => {
    dispatch(clearError());
  }, [dispatch, isAdmin]);

  const handleChange = (e) => setForm({ ...form, [e.target.name]: e.target.value });

  const handleSubmit = async (e) => {
    e.preventDefault();

    const action = isAdmin ? adminLogin : login;
    const result = await dispatch(action(form));
    if (action.fulfilled.match(result)) {
      navigate(redirectByRole(result.payload.user));
    }
  };

  return (
    <div className="auth-page">
    <form className="auth-card" onSubmit={handleSubmit}>
      <h2>{isAdmin ? "Admin Login" : "Login"}</h2>
      {error && <p className="auth-error">{error.message}</p>}
      <input name="email" type="email" placeholder="Email" value={form.email} onChange={handleChange} />
      <input name="password" type="password" placeholder="Password" value={form.password} onChange={handleChange} />
      <button disabled={loading}>{loading ? "Loading..." : "Login"}</button>
      {!isAdmin && <p>No account? <Link to="/register">Register</Link></p>}
    </form>
    </div>
  );
}