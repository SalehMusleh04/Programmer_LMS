import { useCallback, useState } from "react";
import { useDispatch, useSelector } from "react-redux";
import { Camera, Eye, EyeOff, UserRound } from "lucide-react";
import api from "../../../api/axios";
import { setUser } from "../../../store/authSlice";
import { ReportCard, ReportSelect } from "../components/AdminReportingLayout";
import AdminDataState from "../components/ui/AdminDataState";
import AdminPageHeader from "../components/ui/AdminPageHeader";
import { Button } from "../components/ui/Button";
import { Input } from "../components/ui/Input";
import useAdminRequest from "../hooks/useAdminRequest";
import useAdminTheme from "../hooks/useAdminTheme";
import { avatarSource } from "../services/usersApi";
import { formatDate } from "../utils/userManagement";
import "../styles/admin-profile.css";

const endpoint = "/admin/profile";
const blankPasswords = { current_password: "", password: "", password_confirmation: "" };
const errorMessage = (failure) => failure.response?.data?.message ?? "Unable to save changes.";

function FormField({ label, problem, ...props }) {
    return <label className="athar-profile-field">
        <span>{label}</span><Input {...props} aria-invalid={Boolean(problem)} aria-describedby={problem ? props.name + "-error" : undefined} />
        {problem && <small id={props.name + "-error"} role="alert">{problem}</small>}
    </label>;
}

function ProfileForm({ initial }) {
    const dispatch = useDispatch();
    const account = useSelector((state) => state.auth.user);
    const [profile, setProfile] = useState(initial);
    const [details, setDetails] = useState({ name: initial.name, email: initial.email, current_password: "" });
    const [passwords, setPasswords] = useState(blankPasswords);
    const [visible, setVisible] = useState(false);
    const [busy, setBusy] = useState("");
    const [feedback, setFeedback] = useState({});
    const { preferences, updatePreference } = useAdminTheme();
    const emailChanged = details.email !== profile.email;
    const photo = avatarSource(profile.avatar_url);

    async function save(section, input) {
        setBusy(section);
        setFeedback({});
        try {
            if (section === "password") {
                await api.put(endpoint + "/password", input);
                setPasswords(blankPasswords);
            } else {
                const { data } = await api.post(endpoint, input);
                setProfile(data.data);
                dispatch(setUser({ ...account, ...data.data }));
                if (section === "personal") {
                    setDetails({ name: data.data.name, email: data.data.email, current_password: "" });
                }
            }
            setFeedback({ section, success: section === "password" ? "Password changed." : "Profile updated." });
        } catch (failure) {
            setFeedback({ section, error: errorMessage(failure), fields: failure.response?.data?.errors ?? {} });
        } finally { setBusy(""); }
    }

    function updatePhoto(event) {
        const file = event.target.files?.[0];
        if (!file) return;
        if (file.size > 2 * 1024 * 1024) {
            setFeedback({ section: "photo", error: "Choose a JPG, PNG or WebP image up to 2 MB." });
        } else {
            const body = new FormData();
            body.append("avatar", file);
            void save("photo", body);
        }
        event.target.value = "";
    }

    function message(section) {
        if (feedback.section !== section) return null;
        return feedback.success ? <p role="status">{feedback.success}</p> :
            feedback.error && <p role="alert">{feedback.error}</p>;
    }
    const fieldError = (section, name) => feedback.section === section ? feedback.fields?.[name]?.[0] : undefined;

    return <>
        <section className="athar-profile-hero" aria-label="Account summary">
            <div className="athar-profile-picture">{photo ? <img src={photo} alt="" /> : <UserRound size={34} aria-hidden="true" />}</div>
            <div>
                <h2>{profile.name}</h2><p>Administrator · Member since {formatDate(profile.created_at)}</p>
                <label className="athar-profile-upload"><Camera size={16} aria-hidden="true" /> Change photo
                    <input type="file" aria-label="Change profile picture" accept="image/jpeg,image/png,image/webp" onChange={updatePhoto} disabled={!!busy} />
                </label>
                {message("photo")}
            </div>
        </section>
        <div className="athar-profile-grid">
            <ReportCard title="Personal Information">
                <form className="athar-profile-form" onSubmit={(event) => {
                    event.preventDefault();
                    void save("personal", { name: details.name, email: details.email, ...(emailChanged ? { current_password: details.current_password } : {}) });
                }}>
                    <FormField name="name" label="Full name" autoComplete="name" required maxLength={255} value={details.name}
                        problem={fieldError("personal", "name")} onChange={(event) => setDetails({ ...details, name: event.target.value })} />
                    <FormField name="email" label="Email" type="email" autoComplete="email" required maxLength={255} value={details.email}
                        problem={fieldError("personal", "email")} onChange={(event) => setDetails({ ...details, email: event.target.value })} />
                    <FormField name="role" label="Role" value="Administrator" readOnly />
                    {emailChanged && <FormField name="email-current-password" label="Confirm current password" type="password" autoComplete="current-password"
                        required value={details.current_password} problem={fieldError("personal", "current_password")}
                        onChange={(event) => setDetails({ ...details, current_password: event.target.value })} />}
                    <Button type="submit" disabled={!!busy || (details.name === profile.name && !emailChanged)}>Save changes</Button>
                    {message("personal")}
                </form>
            </ReportCard>
            <ReportCard title="Account Security">
                <form className="athar-profile-form" onSubmit={(event) => { event.preventDefault(); void save("password", passwords); }}>
                    {Object.entries({ current_password: "Current password", password: "New password", password_confirmation: "Confirm new password" })
                        .map(([key, label]) => <FormField key={key} name={key} label={label} type={visible ? "text" : "password"} required
                            minLength={key === "current_password" ? undefined : 8} value={passwords[key]}
                            autoComplete={key === "current_password" ? "current-password" : "new-password"}
                            problem={fieldError("password", key)} onChange={(event) => setPasswords({ ...passwords, [key]: event.target.value })} />)}
                    <Button type="button" variant="outline" onClick={() => setVisible((value) => !value)} aria-pressed={visible}>
                        {visible ? <EyeOff size={16} /> : <Eye size={16} />} {visible ? "Hide passwords" : "Show passwords"}
                    </Button>
                    <Button type="submit" disabled={!!busy}>Update password</Button>
                    {message("password")}
                </form>
            </ReportCard>
        </div>
        <ReportCard title="Workspace Preferences">
            <div className="athar-preference-options">
                <ReportSelect label="Appearance" value={preferences.appearance} options={[["light", "Light"], ["dark", "Dark"], ["system", "System"]]}
                    onChange={(value) => updatePreference("appearance", value)} />
                <ReportSelect label="Table density" value={preferences.density} options={[["comfortable", "Comfortable"], ["compact", "Compact"]]}
                    onChange={(value) => updatePreference("density", value)} />
                <ReportSelect label="Sidebar state" value={preferences.collapsed ? "collapsed" : "expanded"} options={[["expanded", "Expanded"], ["collapsed", "Collapsed"]]}
                    onChange={(value) => updatePreference("collapsed", value === "collapsed")} />
                <ReportSelect label="Reduced motion" value={preferences.reducedMotion ? "on" : "off"} options={[["off", "Off"], ["on", "On"]]}
                    onChange={(value) => updatePreference("reducedMotion", value === "on")} />
            </div>
            <p>Preferences are saved for your account in this browser.</p>
        </ReportCard>
    </>;
}

export default function AdminProfilePage() {
    const [revision, setRevision] = useState(0);
    const load = useCallback(async (signal) => {
        const { data } = await api.get(endpoint, { signal });
        return { ...data.data, revision };
    }, [revision]);
    const request = useAdminRequest(load);
    return <div className="athar-users-page athar-profile-page">
        <AdminPageHeader title="My Profile" headingId="athar-profile-heading" />
        <AdminDataState {...request} retry={() => setRevision((value) => value + 1)} loadingLabel="Loading your profile" />
        {request.data && <ProfileForm initial={request.data} />}
    </div>;
}
