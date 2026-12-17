import { useEffect } from "react";
import { useDispatch, useSelector } from "react-redux";
import { Routes, Route } from "react-router-dom";
import { fetchMe } from "./store/authSlice";
import ProtectedRoute from "./components/ProtectedRoute";
import Login from "./pages/auth/Login";
import Register from "./pages/auth/Register";
import Pending from "./pages/auth/Pending";
import Overview from "./features/Instructor/pages/Overview";
import InstructorLayout from "./features/Instructor/components/InstructorLayout";
import MyCourses from "./features/Instructor/pages/MyCourses";
import CourseDetailsPricing from "./features/Instructor/pages/CourseDetailsPricing";
import MainLayout from "./components/layout/MainLayout";
import Home from "./pages/Home";
import Courses from "./pages/Courses";

export default function App() {
  const dispatch = useDispatch();
  const { token, user } = useSelector((state) => state.auth);

  // After refresh: we have a token but no user, so fetch it
  useEffect(() => {
    if (token && !user) dispatch(fetchMe());
  }, [token, user, dispatch]);

  return (
    <Routes>
      <Route element={<MainLayout />}>
  
      <Route path="/courses" element={<Courses />} />

  <Route path="/" element={<Home />} />

  {/* student pages جوّا الـ layout كمان */}
  <Route element={<ProtectedRoute roles={["student"]} />}>
    {/* profile, my-certificates ... بالخطوات الجاية */}
  </Route>
</Route>
      <Route path="/admin/login" element={<Login isAdmin />} />
      <Route path="/login" element={<Login />} />
      <Route path="/register" element={<Register />} />
      <Route path="/pending" element={<Pending />} />


      <Route element={<ProtectedRoute roles={["instructor"]} />}>
        <Route path="/instructor" element={<InstructorLayout />}>
          <Route index element={<Overview />} />
          <Route path="courses" element={<MyCourses />} />
          <Route path="courses/new" element={<CourseDetailsPricing />} />
          <Route path="courses/:courseId/edit" element={<CourseDetailsPricing />} />
        </Route>
      </Route>
      <Route element={<ProtectedRoute roles={["admin"]} />}>
        <Route path="/admin" element={<h1>Admin Dashboard</h1>} />
      </Route>
    </Routes>
  );
}
