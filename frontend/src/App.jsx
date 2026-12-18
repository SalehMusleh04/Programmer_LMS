import { lazy, Suspense, useEffect } from "react";
import { useDispatch, useSelector } from "react-redux";
import { Routes, Route } from "react-router-dom";
import { fetchMe } from "./store/authSlice";

import ProtectedRoute from "./components/ProtectedRoute";
import MainLayout from "./components/layout/MainLayout";

import Login from "./pages/auth/Login";
import Register from "./pages/auth/Register";
import Pending from "./pages/auth/Pending";

import Home from "./pages/Home";
import Courses from "./pages/Courses";
import InstructorPage from "./pages/InstructorPage";
import PaymentSuccess from "./pages/PaymentSuccess";
import PaymentFailed from "./pages/PaymentFailed";
import Profile from "./pages/Profile";
import MyCertificates from "./pages/MyCertificates";
import VerifyCertificate from "./pages/VerifyCertificate";

import Overview from "./features/Instructor/pages/Overview";
import InstructorLayout from "./features/Instructor/components/InstructorLayout";
import MyCourses from "./features/Instructor/pages/MyCourses";
import CourseDetailsPricing from "./features/Instructor/pages/CourseDetailsPricing";
import CurriculumBuilder from "./features/Instructor/pages/CurriculumBuilder";
import VideoLessons from "./features/Instructor/pages/VideoLessons";
import CodingProjects from "./features/Instructor/pages/CodingProjects";
<<<<<<< HEAD
import ResourcesFiles from "./features/Instructor/pages/ResourcesFiles";
import MainLayout from "./components/layout/MainLayout";
import Home from "./pages/Home";
import Courses from "./pages/Courses";
import PaymentSuccess from "./pages/PaymentSuccess";
import PaymentFailed from "./pages/PaymentFailed";
import InstructorPage from "./pages/InstructorPage";
import Profile from "./pages/Profile";
import MyCertificates from "./pages/MyCertificates";
import VerifyCertificate from "./pages/VerifyCertificate";


=======
>>>>>>> 70bf9b3c84aff57e293105e1440b79d31c1516ec

const CourseDetails = lazy(() => import("./pages/CourseDetails"));
const StudentCourses = lazy(() => import("./pages/StudentCourses"));
const CoursePlayer = lazy(() => import("./pages/CoursePlayer"));
const StudentQuiz = lazy(() => import("./pages/StudentQuiz"));
const AIQuiz = lazy(() => import("./features/Instructor/pages/AIQuiz"));
const AdminRoutes = lazy(() => import("./features/admin/routes/AdminRoutes"));

export default function App() {
    const dispatch = useDispatch();
    const { token, user } = useSelector((state) => state.auth);

    useEffect(() => {
        if (token && !user) dispatch(fetchMe());
    }, [token, user, dispatch]);

    return (
        <Routes>
            <Route element={<MainLayout />}>
                <Route path="/" element={<Home />} />
                <Route path="/courses" element={<Courses />} />

                <Route
                    path="/courses/:courseId"
                    element={
                        <Suspense fallback={<p className="state-msg">Loading...</p>}>
                            <CourseDetails />
                        </Suspense>
                    }
                />

<<<<<<< HEAD
      <Route element={<ProtectedRoute roles={["instructor"]} />}>
        <Route path="/instructor" element={<InstructorLayout />}>
          <Route index element={<Overview />} />
          <Route path="courses" element={<MyCourses />} />
          <Route path="quizzes/*" element={
            <Suspense fallback={<p className="state-msg">Loading quizzes…</p>}>
              <AIQuiz />
            </Suspense>
          } />
          <Route path="courses/new" element={<CourseDetailsPricing />} />
          <Route path="courses/:courseId/edit" element={<CourseDetailsPricing />} />
          <Route path="courses/:courseId/curriculum" element={<CurriculumBuilder />} />
          <Route path="courses/:courseId/videos" element={<VideoLessons />} />
          <Route path="courses/:courseId/projects" element={<CodingProjects />} />
          <Route path="courses/:courseId/resources" element={<ResourcesFiles />} />
        </Route>
      </Route>
        <Route
            path="/admin/*"
            element={
                <Suspense fallback={<p>Loading...</p>}>
                    <AdminRoutes />
                </Suspense>
            }
        />
    </Routes>
  );
}
=======
                <Route path="/instructors/:id" element={<InstructorPage />} />
                <Route path="/verify" element={<VerifyCertificate />} />
                <Route path="/verify/:code" element={<VerifyCertificate />} />

                <Route element={<ProtectedRoute roles={["student"]} />}>
                    <Route
                        path="/my-courses"
                        element={
                            <Suspense fallback={<p className="state-msg">Loading...</p>}>
                                <StudentCourses />
                            </Suspense>
                        }
                    />

                    <Route
                        path="/courses/:courseId/learn"
                        element={
                            <Suspense fallback={<p className="state-msg">Loading...</p>}>
                                <CoursePlayer />
                            </Suspense>
                        }
                    />

                    <Route
                        path="/courses/:courseId/quizzes/:quizId"
                        element={
                            <Suspense fallback={<p className="state-msg">Loading...</p>}>
                                <StudentQuiz />
                            </Suspense>
                        }
                    />

                    <Route path="/payment/success" element={<PaymentSuccess />} />
                    <Route path="/payment/failed" element={<PaymentFailed />} />
                    <Route path="/profile" element={<Profile />} />
                    <Route path="/my-certificates" element={<MyCertificates />} />
                </Route>
            </Route>

            <Route path="/login" element={<Login />} />
            <Route path="/register" element={<Register />} />
            <Route path="/pending" element={<Pending />} />

            <Route element={<ProtectedRoute roles={["instructor"]} />}>
                <Route path="/instructor" element={<InstructorLayout />}>
                    <Route index element={<Overview />} />
                    <Route path="courses" element={<MyCourses />} />

                    <Route
                        path="quizzes/*"
                        element={
                            <Suspense fallback={<p className="state-msg">Loading quizzes...</p>}>
                                <AIQuiz />
                            </Suspense>
                        }
                    />

                    <Route path="courses/new" element={<CourseDetailsPricing />} />
                    <Route path="courses/:courseId/edit" element={<CourseDetailsPricing />} />
                    <Route path="courses/:courseId/curriculum" element={<CurriculumBuilder />} />
                    <Route path="courses/:courseId/videos" element={<VideoLessons />} />
                    <Route path="courses/:courseId/projects" element={<CodingProjects />} />
                </Route>
            </Route>

            <Route
                path="/admin/*"
                element={
                    <Suspense fallback={<p>Loading...</p>}>
                        <AdminRoutes />
                    </Suspense>
                }
            />
        </Routes>
    );
}
>>>>>>> 70bf9b3c84aff57e293105e1440b79d31c1516ec
