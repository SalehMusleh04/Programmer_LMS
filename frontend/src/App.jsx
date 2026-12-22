import { lazy, Suspense, useEffect } from "react";
import { useDispatch, useSelector } from "react-redux";
import { Route, Routes } from "react-router-dom";
import { fetchMe } from "./store/authSlice";

import ProtectedRoute from "./components/ProtectedRoute";
import MainLayout from "./components/layout/MainLayout";
import UserAuthTheme from "./components/layout/UserAuthTheme";
import Login from "./pages/auth/Login";
import Register from "./pages/auth/Register";
import Pending from "./pages/auth/Pending";
import Home from "./pages/Home";
import Courses from "./pages/Courses";
import About from "./pages/About";
import InstructorPage from "./pages/InstructorPage";
import PaymentSuccess from "./pages/PaymentSuccess";
import PaymentFailed from "./pages/PaymentFailed";
import Profile from "./pages/Profile";
import MyCertificates from "./pages/MyCertificates";
import VerifyCertificate from "./pages/VerifyCertificate";
import AboutUs from "./pages/AboutUs";

import Overview from "./features/Instructor/pages/Overview";
import InstructorLayout from "./features/Instructor/components/InstructorLayout";
import MyCourses from "./features/Instructor/pages/MyCourses";
import CourseDetailsPricing from "./features/Instructor/pages/CourseDetailsPricing";
import CurriculumBuilder from "./features/Instructor/pages/CurriculumBuilder";
import VideoLessons from "./features/Instructor/pages/VideoLessons";
import CodingProjects from "./features/Instructor/pages/CodingProjects";
import ResourcesFiles from "./features/Instructor/pages/ResourcesFiles";
import SubmitForApproval from "./features/Instructor/pages/SubmitForApproval";
import Earnings from "./features/Instructor/pages/Earnings";
import ProjectSubmissions from "./features/Instructor/pages/ProjectSubmissions";
import Students from "./features/Instructor/pages/Students";
import Reviews from "./features/Instructor/pages/Reviews";
import InstructorProfile from "./features/Instructor/pages/InstructorProfile";

const CourseDetails = lazy(() => import("./pages/CourseDetails"));
const StudentCourses = lazy(() => import("./pages/StudentCourses"));
const CoursePlayer = lazy(() => import("./pages/CoursePlayer"));
const StudentQuiz = lazy(() => import("./pages/StudentQuiz"));
const StudentAIQuiz = lazy(() => import("./pages/StudentAIQuiz"));
const AIQuiz = lazy(() => import("./features/Instructor/pages/AIQuiz"));
const AdminRoutes = lazy(() => import("./features/admin/routes/AdminRoutes"));

const PageLoader = ({ children, label = "Loading..." }) => (
  <Suspense fallback={<p className="state-msg">{label}</p>}>
    {children}
  </Suspense>
);

export default function App() {
  const dispatch = useDispatch();
  const { token, user, sessionStatus } = useSelector((state) => state.auth);

  useEffect(() => {
    if (token && !user && sessionStatus === "idle") dispatch(fetchMe());
  }, [token, user, sessionStatus, dispatch]);

  return (
    <Routes>
      <Route element={<MainLayout />}>
        <Route path="/" element={<Home />} />
        <Route path="/courses" element={<Courses />} />
        <Route path="/about" element={<About />} />
        <Route
          path="/courses/:courseId"
          element={
            <PageLoader>
              <CourseDetails />
            </PageLoader>
          }
        />
        <Route path="/instructors/:id" element={<InstructorPage />} />
        <Route path="/verify" element={<VerifyCertificate />} />
        <Route path="/verify/:code" element={<VerifyCertificate />} />
        <Route path="/about" element={<AboutUs />} />

        <Route element={<ProtectedRoute roles={["student"]} />}>
          <Route
            path="/my-courses"
            element={
              <PageLoader>
                <StudentCourses />
              </PageLoader>
            }
          />
          <Route
            path="/courses/:courseId/learn"
            element={
              <PageLoader>
                <CoursePlayer />
              </PageLoader>
            }
          />
          <Route
            path="/courses/:courseId/quizzes/:quizId"
            element={
              <PageLoader>
                <StudentQuiz />
              </PageLoader>
            }
          />
          <Route
            path="/courses/:courseId/ai-quizzes/:quizId/attempts/:attemptId"
            element={
              <PageLoader label="Loading attempt…">
                <StudentAIQuiz />
              </PageLoader>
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
      <Route path="/pending" element={<UserAuthTheme><Pending /></UserAuthTheme>} />

      <Route element={<ProtectedRoute roles={["instructor"]} />}>
        <Route path="/instructor" element={<InstructorLayout />}>
          <Route index element={<Overview />} />
          <Route path="courses" element={<MyCourses />} />
          <Route
            path="quizzes/*"
            element={
              <PageLoader label="Loading quizzes…">
                <AIQuiz />
              </PageLoader>
            }
          />
          <Route path="courses/new" element={<CourseDetailsPricing />} />
          <Route path="courses/:courseId/edit" element={<CourseDetailsPricing />} />
          <Route path="courses/:courseId/curriculum" element={<CurriculumBuilder />} />
          <Route path="courses/:courseId/videos" element={<VideoLessons />} />
          <Route path="courses/:courseId/projects" element={<CodingProjects />} />
          <Route path="courses/:courseId/resources" element={<ResourcesFiles />} />
          <Route path="courses/:courseId/submit" element={<SubmitForApproval />} />
          <Route path="earnings" element={<Earnings />} />
          <Route
            path="courses/:courseId/submissions"
            element={<ProjectSubmissions />}
          />
          <Route path="students" element={<Students />} />
          <Route path="reviews" element={<Reviews />} />
          <Route path="profile" element={<InstructorProfile />} />
        </Route>
      </Route>

      <Route
        path="/admin/*"
        element={
          <PageLoader>
            <AdminRoutes />
          </PageLoader>
        }
      />
    </Routes>
  );
}
