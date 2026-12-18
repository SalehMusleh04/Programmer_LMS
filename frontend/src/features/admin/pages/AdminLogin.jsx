import { useSelector } from "react-redux";
import { Navigate } from "react-router-dom";
import { GraduationCap, ShieldCheck } from "lucide-react";

import ThemeToggle from "../components/ThemeToggle";
import AdminLoginPanel from "../components/AdminLoginPanel";
import AdminLoginForm from "../components/AdminLoginForm";

import "../styles/admin-login.css";

export default function AdminLogin() {
    const { user, token } = useSelector((state) => state.auth);

    if (token && user?.role === "admin") {
        return (
            <Navigate
                to="/admin"
                replace
            />
        );
    }

    return (
        <main className="admin-login-page">
            <header className="admin-login-header">
                <div className="admin-login-brand">
                    <div className="admin-login-brand-icon">
                        <GraduationCap aria-hidden="true" />
                    </div>

                    <span>Programmer LMS</span>
                </div>

                <ThemeToggle />
            </header>

            <div className="admin-login-layout">
                <AdminLoginPanel />

                <section className="admin-login-form-section">
                    <div className="admin-login-form-container">
                        <h1>Admin sign in</h1>

                        <p className="admin-login-description">
                            Enter your credentials to access the administration workspace.
                        </p>

                        <AdminLoginForm />

                        <div className="admin-login-security">
                            <ShieldCheck
                                size={16}
                                aria-hidden="true"
                            />
                            Authorized administrators only.
                        </div>
                    </div>
                </section>
            </div>
        </main>
    );
}
