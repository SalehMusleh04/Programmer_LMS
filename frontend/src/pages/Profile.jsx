import { useEffect, useState } from "react";
import { useDispatch, useSelector } from "react-redux";
import { Link } from "react-router-dom";
import {
  fetchProfile, updateProfile, changePassword, fetchMyPayments, clearProfileMessages,
} from "../store/profileSlice";
import "../style/profile.css";

const TABS = [
  { key: "info", label: "Edit profile" },
  { key: "password", label: "Password" },
  { key: "payments", label: "Payment history" },
];

// Laravel validation errors look like { errors: { phone: ["The phone has already been taken."] } }
const fieldError = (error, field) => error?.errors?.[field]?.[0];

export default function Profile() {
  const dispatch = useDispatch();
  const { user } = useSelector((state) => state.auth);
  const p = useSelector((state) => state.profile);
  const [tab, setTab] = useState("info");

  // ---------- edit form ----------
  const [form, setForm] = useState({ name: "", phone: "", bio: "" });
  const [avatarFile, setAvatarFile] = useState(null);
  const [preview, setPreview] = useState(null);
  const [removeAvatar, setRemoveAvatar] = useState(false);

  // ---------- password form ----------
  const emptyPassword = { current_password: "", password: "", password_confirmation: "" };
  const [pw, setPw] = useState(emptyPassword);

  useEffect(() => {
    dispatch(fetchProfile());
    return () => dispatch(clearProfileMessages());
  }, [dispatch]);

  // fill the form with the current user data
  useEffect(() => {
    if (user) setForm({ name: user.name ?? "", phone: user.phone ?? "", bio: user.bio ?? "" });
  }, [user]);

  // payments are loaded only when the tab is opened
  useEffect(() => {
    if (tab === "payments") dispatch(fetchMyPayments());
    dispatch(clearProfileMessages());
  }, [tab, dispatch]);

  // free the preview URL when it changes (avoid memory leaks)
  useEffect(() => () => preview && URL.revokeObjectURL(preview), [preview]);

  if (!user) return <p className="state-msg">Loading...</p>;

  const handleAvatar = (e) => {
    const file = e.target.files[0];
    if (!file) return;
    setAvatarFile(file);
    setRemoveAvatar(false);
    setPreview(URL.createObjectURL(file)); // show the photo before uploading
  };

  const handleRemoveAvatar = () => {
    setAvatarFile(null);
    setPreview(null);
    setRemoveAvatar(true);
  };

  const handleSave = async (e) => {
    e.preventDefault();
    // FormData because we may send a file
    const data = new FormData();
    data.append("name", form.name);
    data.append("phone", form.phone);
    data.append("bio", form.bio);
    if (avatarFile) data.append("avatar", avatarFile);
    if (removeAvatar) data.append("remove_avatar", "1");

    const result = await dispatch(updateProfile(data));
    if (updateProfile.fulfilled.match(result)) {
      setAvatarFile(null);
      setPreview(null);
      setRemoveAvatar(false);
    }
  };

  const handlePassword = async (e) => {
    e.preventDefault();
    const result = await dispatch(changePassword(pw));
    if (changePassword.fulfilled.match(result)) setPw(emptyPassword);
  };

  const shownAvatar = preview ?? (removeAvatar ? null : user.avatar_url);
  const joined = new Date(user.created_at).toLocaleDateString(undefined, { month: "long", year: "numeric" });

  return (
    <div className="profile-page">
      {/* ---------- header ---------- */}
      <section className="profile-hero">
        <div className="profile-avatar">
          {shownAvatar ? <img src={shownAvatar} alt={user.name} /> : user.name?.[0]?.toUpperCase()}
        </div>
        <div className="profile-hero-info">
          <h1>{user.name}</h1>
          <p>{user.email}</p>
          <small>Member since {joined}</small>
        </div>
        <Link to="/my-courses" className="btn btn-white btn-sm">My courses →</Link>
      </section>

      {/* ---------- stats ---------- */}
      <div className="profile-stats">
        <div><strong>{p.stats?.enrolled ?? "–"}</strong><span>Enrolled</span></div>
        <div><strong>{p.stats?.completed ?? "–"}</strong><span>Completed</span></div>
        <div><strong>{p.stats?.certificates ?? "–"}</strong><span>Certificates</span></div>
        <div><strong>{p.stats?.reviews ?? "–"}</strong><span>Reviews</span></div>
      </div>

      {/* ---------- tabs ---------- */}
      <div className="profile-card">
        <div className="profile-tabs">
          {TABS.map((t) => (
            <button key={t.key} className={tab === t.key ? "active" : ""} onClick={() => setTab(t.key)}>
              {t.label}
            </button>
          ))}
        </div>

        {/* ===== Edit profile ===== */}
        {tab === "info" && (
          <form className="profile-form" onSubmit={handleSave}>
            <div className="avatar-row">
              <div className="profile-avatar small">
                {shownAvatar ? <img src={shownAvatar} alt="" /> : user.name?.[0]?.toUpperCase()}
              </div>
              <label className="btn btn-outline btn-sm">
                Change photo
                <input type="file" accept="image/png,image/jpeg,image/webp" onChange={handleAvatar} hidden />
              </label>
              {shownAvatar && (
                <button type="button" className="link-btn" onClick={handleRemoveAvatar}>Remove</button>
              )}
            </div>
            {fieldError(p.saveError, "avatar") && <small className="field-error">{fieldError(p.saveError, "avatar")}</small>}

            <label>
              Full name
              <input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required />
            </label>
            {fieldError(p.saveError, "name") && <small className="field-error">{fieldError(p.saveError, "name")}</small>}

            <label>
              Email
              <input value={user.email} disabled />
            </label>

            <label>
              Phone
              <input value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} placeholder="07XXXXXXXX" />
            </label>
            {fieldError(p.saveError, "phone") && <small className="field-error">{fieldError(p.saveError, "phone")}</small>}

            <label>
              Bio
              <textarea
                rows={4}
                maxLength={1000}
                value={form.bio}
                onChange={(e) => setForm({ ...form, bio: e.target.value })}
                placeholder="Tell us a little about yourself"
              />
            </label>

            {p.saveMessage && <p className="form-success">{p.saveMessage}</p>}
            {p.saveError && !p.saveError.errors && <p className="buy-error">{p.saveError.message}</p>}

            <button className="btn btn-teal" disabled={p.saving}>{p.saving ? "Saving..." : "Save changes"}</button>
          </form>
        )}

        {/* ===== Password ===== */}
        {tab === "password" && (
          <form className="profile-form" onSubmit={handlePassword}>
            <label>
              Current password
              <input type="password" value={pw.current_password} onChange={(e) => setPw({ ...pw, current_password: e.target.value })} required />
            </label>
            {fieldError(p.passwordError, "current_password") && <small className="field-error">{fieldError(p.passwordError, "current_password")}</small>}

            <label>
              New password
              <input type="password" value={pw.password} onChange={(e) => setPw({ ...pw, password: e.target.value })} minLength={8} required />
            </label>
            {fieldError(p.passwordError, "password") && <small className="field-error">{fieldError(p.passwordError, "password")}</small>}

            <label>
              Confirm new password
              <input type="password" value={pw.password_confirmation} onChange={(e) => setPw({ ...pw, password_confirmation: e.target.value })} required />
            </label>

            <small className="hint">Changing your password signs you out on your other devices.</small>
            {p.passwordMessage && <p className="form-success">{p.passwordMessage}</p>}

            <button className="btn btn-teal" disabled={p.passwordSaving}>
              {p.passwordSaving ? "Saving..." : "Change password"}
            </button>
          </form>
        )}

        {/* ===== Payments ===== */}
        {tab === "payments" && (
          <div className="payments-table-wrap">
            {p.paymentsLoading ? (
              <p className="state-msg">Loading payments...</p>
            ) : p.payments.length === 0 ? (
              <p className="state-msg">No payments yet.</p>
            ) : (
              <table className="payments-table">
                <thead>
                  <tr><th>Course</th><th>Amount</th><th>Status</th><th>Date</th></tr>
                </thead>
                <tbody>
                  {p.payments.map((pay) => (
                    <tr key={pay.id}>
                      <td><Link to={`/courses/${pay.course_id}`}>{pay.course?.title}</Link></td>
                      <td>${pay.amount} {pay.currency?.toUpperCase()}</td>
                      <td><span className={`status-tag ${pay.status}`}>{pay.status}</span></td>
                      <td>{new Date(pay.created_at).toLocaleDateString()}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}
          </div>
        )}
      </div>
    </div>
  );
}