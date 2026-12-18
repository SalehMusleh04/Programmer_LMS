import { Routes, Route } from "react-router-dom";

import "@fontsource/inter/latin-400.css";
import "@fontsource/inter/latin-500.css";
import "@fontsource/inter/latin-600.css";
import "@fontsource/inter/latin-700.css";

import "@fontsource/plus-jakarta-sans/latin-600.css";
import "@fontsource/plus-jakarta-sans/latin-700.css";

import "../styles/tailwind.css";
import "../styles/admin.css";

import { AdminThemeProvider } from "../context/AdminThemeProvider";
import ThemeToggle from "../components/ThemeToggle";
import AdminProtectedRoute from "./AdminProtectedRoute";
import AdminLogin from "../pages/AdminLogin";

export default function AdminRoutes() {
    return (
        <AdminThemeProvider>
            <Routes>
                <Route
                    path="login"
                    element={<AdminLogin />}
                />

                <Route element={<AdminProtectedRoute />}>
                    <Route
                        index
                        element={
                            <div className="adm:p-8">
                                <div className="adm:flex adm:items-center adm:justify-between">
                                    <h1 className="adm:text-[28px] adm:font-bold">
                                        Admin Dashboard
                                    </h1>

                                    <ThemeToggle />
                                </div>
                            </div>
                        }
                    />
                </Route>
            </Routes>
        </AdminThemeProvider>
    );
}
