import { ShieldCheck, Users, BookOpen, ChartNoAxesCombined, ClipboardCheck } from "lucide-react";

const features = [
    { icon: Users, label: "User management" },
    { icon: BookOpen, label: "Course management" },
    { icon: ChartNoAxesCombined, label: "Platform analytics" },
    { icon: ClipboardCheck, label: "Content moderation" },
];

export default function AdminLoginPanel() {
    return (
        <section className="admin-login-panel">
            <div className="admin-login-panel-heading">
                <div className="admin-login-shield">
                    <ShieldCheck aria-hidden="true" />
                </div>

                <h2>Platform administration.</h2>

                <p>Authorized access only.</p>
            </div>

            <div
                className="admin-login-divider"
                aria-hidden="true"
            />

            <ul className="admin-login-features">
                {features.map(({ icon: Icon, label }) => (
                    <li key={label}>
                        <div className="admin-login-feature-icon">
                            <Icon aria-hidden="true" />
                        </div>

                        <span>{label}</span>
                    </li>
                ))}
            </ul>

            <footer className="admin-login-panel-footer">
                <span aria-hidden="true" />
                Admin workspace
            </footer>
        </section>
    );
}
