import { useEffect, useRef, useState } from "react";
import { useDispatch } from "react-redux";
import { fetchMe } from "../../../store/authSlice";
import {
  getInstructorProfile,
  updateInstructorProfile,
  updateInstructorEmail,
  updateInstructorPassword,
} from "../api/instructorProfileApi";
import "../styles/instructorProfile.css";

function parseError(err) {
  const data = err?.response?.data;
  return {
    errors: data?.errors || {},
    message: data?.message || "Something went wrong. Please try again.",
  };
}

function Field({ label, error, children }) {
  return (
    <label className="ip-field">
      <span>{label}</span>
      {children}
      {error && <small className="ip-error">{error[0]}</small>}
    </label>
  );
}

function Alert({ alert }) {
  if (!alert) return null;
  return <div className={`ip-alert ${alert.type}`}>{alert.text}</div>;
}

export default function InstructorProfile() {
  const dispatch = useDispatch();
  const fileRef = useRef(null);

  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState("");

  const [form, setForm] = useState({});
  const [avatarFile, setAvatarFile] = useState(null);
  const [avatarPreview, setAvatarPreview] = useState(null);
  const [cvFile, setCvFile] = useState(null);
  const [saving, setSaving] = useState(false);
  const [profileErrors, setProfileErrors] = useState({});
  const [profileAlert, setProfileAlert] = useState(null);

  const [emailForm, setEmailForm] = useState({
    email: "",
    current_password: "",
  });
  const [emailSaving, setEmailSaving] = useState(false);
  const [emailErrors, setEmailErrors] = useState({});
  const [emailAlert, setEmailAlert] = useState(null);

  const emptyPass = {
    current_password: "",
    password: "",
    password_confirmation: "",
  };
  const [passForm, setPassForm] = useState(emptyPass);
  const [passSaving, setPassSaving] = useState(false);
  const [passErrors, setPassErrors] = useState({});
  const [passAlert, setPassAlert] = useState(null);

  function hydrate(res) {
    setData(res);
    const { profile, application } = res;
    setForm({
      name: profile.name || "",
      phone: profile.phone || "",
      bio: profile.bio || "",
      specialization: application?.specialization || "",
      experience_years: application?.experience_years ?? 0,
      portfolio_url: application?.portfolio_url || "",
      github_url: application?.github_url || "",
    });
    setEmailForm((f) => ({ ...f, email: profile.email || "" }));
  }

  useEffect(() => {
    getInstructorProfile()
      .then(hydrate)
      .catch((err) => setLoadError(parseError(err).message))
      .finally(() => setLoading(false));
  }, []);

  useEffect(() => {
    return () => avatarPreview && URL.revokeObjectURL(avatarPreview);
  }, [avatarPreview]);

  const setField = (key) => (e) =>
    setForm((f) => ({ ...f, [key]: e.target.value }));

  function pickAvatar(e) {
    const file = e.target.files?.[0];
    if (!file) return;
    setAvatarFile(file);
    setAvatarPreview(URL.createObjectURL(file));
  }

  async function saveProfile(e) {
    e.preventDefault();
    setSaving(true);
    setProfileErrors({});
    setProfileAlert(null);

    const fd = new FormData();
    [
      "name",
      "phone",
      "bio",
      "specialization",
      "experience_years",
      "portfolio_url",
      "github_url",
    ].forEach((k) => fd.append(k, form[k] ?? ""));
    if (cvFile) fd.append("cv_file", cvFile);
    if (avatarFile) fd.append("avatar", avatarFile);

    try {
      const res = await updateInstructorProfile(fd);
      hydrate(res);
      setAvatarFile(null);
      setAvatarPreview(null);
      setCvFile(null);
      setProfileAlert({ type: "success", text: res.message });
      dispatch(fetchMe());
    } catch (err) {
      const { errors, message } = parseError(err);
      setProfileErrors(errors);
      setProfileAlert({ type: "error", text: message });
    } finally {
      setSaving(false);
    }
  }

  async function saveEmail(e) {
    e.preventDefault();
    setEmailSaving(true);
    setEmailErrors({});
    setEmailAlert(null);
    try {
      const res = await updateInstructorEmail(emailForm);
      setData((d) => ({
        ...d,
        profile: { ...d.profile, email: res.email, email_verified: false },
      }));
      setEmailForm({ email: res.email, current_password: "" });
      setEmailAlert({ type: "success", text: res.message });
      dispatch(fetchMe());
    } catch (err) {
      const { errors, message } = parseError(err);
      setEmailErrors(errors);
      setEmailAlert({ type: "error", text: message });
    } finally {
      setEmailSaving(false);
    }
  }

  async function savePassword(e) {
    e.preventDefault();
    setPassSaving(true);
    setPassErrors({});
    setPassAlert(null);
    try {
      const res = await updateInstructorPassword(passForm);
      setPassForm(emptyPass);
      setPassAlert({ type: "success", text: res.message });
    } catch (err) {
      const { errors, message } = parseError(err);
      setPassErrors(errors);
      setPassAlert({ type: "error", text: message });
    } finally {
      setPassSaving(false);
    }
  }

  if (loading) return <p className="state-msg">Loading profile…</p>;
  if (loadError) return <p className="state-msg error">{loadError}</p>;

  const { profile, application } = data;
  const avatarSrc = avatarPreview || profile.avatar;

  return (
    <div className="ip-page">
      <div className="ip-title">
        <h1>My Profile</h1>
        <p>Manage your personal information, email and password.</p>
      </div>

      <section className="ip-card ip-summary">
        <div className="ip-avatar">
          {avatarSrc ? (
            <img src={avatarSrc} alt={profile.name} />
          ) : (
            <span>{profile.name?.slice(0, 1) || "I"}</span>
          )}
        </div>
        <div className="ip-summary-info">
          <h2>{profile.name}</h2>
          <p>{profile.email}</p>
          <div className="ip-badges">
            <span className={`ip-badge ${profile.status}`}>
              {profile.status}
            </span>
            <span
              className={`ip-badge ${profile.email_verified ? "active" : "pending"}`}
            >
              {profile.email_verified ? "Email verified" : "Email not verified"}
            </span>
          </div>
        </div>
        <small className="ip-joined">
          Joined {new Date(profile.joined_at).toLocaleDateString()}
        </small>
      </section>

      <form className="ip-card" onSubmit={saveProfile}>
        <h3>Personal information</h3>

        <div className="ip-avatar-row">
          <div className="ip-avatar sm">
            {avatarSrc ? (
              <img src={avatarSrc} alt="" />
            ) : (
              <span>{profile.name?.slice(0, 1) || "I"}</span>
            )}
          </div>
          <div>
            <button
              type="button"
              className="btn btn-outline btn-sm"
              onClick={() => fileRef.current?.click()}
            >
              Change photo
            </button>
            <input
              ref={fileRef}
              type="file"
              accept="image/png,image/jpeg,image/webp"
              hidden
              onChange={pickAvatar}
            />
            <small className="ip-hint">JPG, PNG or WEBP — max 2MB</small>
            {profileErrors.avatar && (
              <small className="ip-error">{profileErrors.avatar[0]}</small>
            )}
          </div>
        </div>

        <div className="ip-grid">
          <Field label="Full name" error={profileErrors.name}>
            <input value={form.name} onChange={setField("name")} required />
          </Field>
          <Field label="Phone" error={profileErrors.phone}>
            <input
              value={form.phone}
              onChange={setField("phone")}
              placeholder="+962..."
            />
          </Field>
        </div>

        <Field label="Bio" error={profileErrors.bio}>
          <textarea rows={4} value={form.bio} onChange={setField("bio")} />
        </Field>

        <div className="ip-divider">
          <h3>Instructor information</h3>
          {application && (
            <span className={`ip-badge ${application.status}`}>
              Application {application.status}
            </span>
          )}
        </div>

        {application?.status === "rejected" && application.admin_note && (
          <div className="ip-alert error">
            Admin note: {application.admin_note}
          </div>
        )}

        <div className="ip-grid">
          <Field label="Specialization" error={profileErrors.specialization}>
            <input
              value={form.specialization}
              onChange={setField("specialization")}
              required
            />
          </Field>
          <Field
            label="Years of experience"
            error={profileErrors.experience_years}
          >
            <input
              type="number"
              min="0"
              max="60"
              value={form.experience_years}
              onChange={setField("experience_years")}
              required
            />
          </Field>
          <Field label="Portfolio URL" error={profileErrors.portfolio_url}>
            <input
              type="url"
              value={form.portfolio_url}
              onChange={setField("portfolio_url")}
              placeholder="https://"
            />
          </Field>
          <Field label="GitHub URL" error={profileErrors.github_url}>
            <input
              type="url"
              value={form.github_url}
              onChange={setField("github_url")}
              placeholder="https://github.com/..."
            />
          </Field>
        </div>

        <Field
          label="CV (PDF / DOC / DOCX, max 5MB)"
          error={profileErrors.cv_file}
        >
          <input
            type="file"
            accept=".pdf,.doc,.docx"
            onChange={(e) => setCvFile(e.target.files?.[0] || null)}
          />
          {application?.cv_file && !cvFile && (
            <a
              className="ip-link"
              href={application.cv_file}
              target="_blank"
              rel="noreferrer"
            >
              View current CV
            </a>
          )}
        </Field>

        <Alert alert={profileAlert} />
        <div className="ip-actions">
          <button className="btn btn-teal" disabled={saving}>
            {saving ? "Saving…" : "Save changes"}
          </button>
        </div>
      </form>

      <form className="ip-card" onSubmit={saveEmail}>
        <h3>Change email</h3>
        <div className="ip-grid">
          <Field label="New email" error={emailErrors.email}>
            <input
              type="email"
              value={emailForm.email}
              onChange={(e) =>
                setEmailForm((f) => ({ ...f, email: e.target.value }))
              }
              required
            />
          </Field>
          <Field label="Current password" error={emailErrors.current_password}>
            <input
              type="password"
              autoComplete="current-password"
              value={emailForm.current_password}
              onChange={(e) =>
                setEmailForm((f) => ({
                  ...f,
                  current_password: e.target.value,
                }))
              }
              required
            />
          </Field>
        </div>
        <Alert alert={emailAlert} />
        <div className="ip-actions">
          <button className="btn btn-teal" disabled={emailSaving}>
            {emailSaving ? "Updating…" : "Update email"}
          </button>
        </div>
      </form>

      <form className="ip-card" onSubmit={savePassword}>
        <h3>Reset password</h3>
        <Field label="Current password" error={passErrors.current_password}>
          <input
            type="password"
            autoComplete="current-password"
            value={passForm.current_password}
            onChange={(e) =>
              setPassForm((f) => ({ ...f, current_password: e.target.value }))
            }
            required
          />
        </Field>
        <div className="ip-grid">
          <Field label="New password" error={passErrors.password}>
            <input
              type="password"
              autoComplete="new-password"
              minLength={8}
              value={passForm.password}
              onChange={(e) =>
                setPassForm((f) => ({ ...f, password: e.target.value }))
              }
              required
            />
          </Field>
          <Field label="Confirm new password">
            <input
              type="password"
              autoComplete="new-password"
              value={passForm.password_confirmation}
              onChange={(e) =>
                setPassForm((f) => ({
                  ...f,
                  password_confirmation: e.target.value,
                }))
              }
              required
            />
          </Field>
        </div>
        <Alert alert={passAlert} />
        <div className="ip-actions">
          <button className="btn btn-teal" disabled={passSaving}>
            {passSaving ? "Updating…" : "Update password"}
          </button>
        </div>
      </form>
    </div>
  );
}
