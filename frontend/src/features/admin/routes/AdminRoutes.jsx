import { lazy, Suspense } from "react";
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
import { Spinner } from "../components/ui/Spinner";

const AdminInstructorApplications = lazy(() => import("../pages/AdminInstructorApplications"));
const AdminUsers = lazy(() => import("../pages/AdminUsers"));
const AdminCatalog = lazy(() => import("../pages/AdminCatalog"));
const AdminPayments = lazy(() => import("../pages/AdminPayments"));
const AdminReviews = lazy(() => import("../pages/AdminReviews"));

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
                        <Route path="payments/:id?" element={<Suspense fallback={<Spinner />}><AdminPayments /></Suspense>} />
                        <Route path="reviews/:id?" element={<Suspense fallback={<Spinner />}><AdminReviews /></Suspense>} />
                        <Route path="instructor-applications" element={<Suspense fallback={<Spinner />}><AdminInstructorApplications /></Suspense>} />
                        <Route path="users/:id?" element={<Suspense fallback={<Spinner />}><AdminUsers /></Suspense>} />
                        <Route path="instructors/:id?" element={<Suspense fallback={<Spinner />}><AdminUsers key="instructors" scope="instructors" /></Suspense>} />
                        <Route path="students/:id?" element={<Suspense fallback={<Spinner />}><AdminUsers key="students" scope="students" /></Suspense>} />
                        <Route path="categories/:id?" element={<Suspense fallback={<Spinner />}><AdminCatalog key="categories" scope="categories" /></Suspense>} />
                        <Route path="courses/:id?" element={<Suspense fallback={<Spinner />}><AdminCatalog key="courses" scope="courses" /></Suspense>} />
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
