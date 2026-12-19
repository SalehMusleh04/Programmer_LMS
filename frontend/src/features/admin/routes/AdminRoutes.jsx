import { Routes, Route } from "react-router-dom";

import "@fontsource/inter/latin-400.css";
import "@fontsource/inter/latin-500.css";
import "@fontsource/inter/latin-600.css";
import "@fontsource/inter/latin-700.css";

import "@fontsource/plus-jakarta-sans/latin-600.css";
import "@fontsource/plus-jakarta-sans/latin-700.css";

import "../styles/tailwind.css";
import "../styles/admin.css";
import "../styles/admin-course-submissions.css";

import { AdminThemeProvider } from "../context/AdminThemeProvider";
import AdminProtectedRoute from "./AdminProtectedRoute";
import AdminLogin from "../pages/AdminLogin";
import AdminLayout from "../layouts/AdminLayout";
import AdminCourseSubmissions from "../pages/AdminCourseSubmissions";

export default function AdminRoutes() {
    return (
        <AdminThemeProvider>
            <Routes>
                <Route
                    path="login"
                    element={<AdminLogin />}
                />

                <Route element={<AdminProtectedRoute />}>
                    <Route element={<AdminLayout />}>
                        <Route
                            index
                            element={
                                <div>
                                    <div className="adm:flex adm:items-center adm:justify-between">
                                        <h1 className="adm:text-[28px] adm:font-bold">
                                            Admin Dashboard
                                        </h1>
                                    </div>
                                </div>
                            }
                        />
                        <Route path="course-submissions" element={<AdminCourseSubmissions />} />
                        <Route path="course-submissions/:submissionId" element={<AdminCourseSubmissions />} />
                    </Route>
                </Route>
            </Routes>
        </AdminThemeProvider>
    );
}
