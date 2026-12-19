import { BookOpen, ChartNoAxesCombined, ClipboardCheck, GraduationCap, LayoutDashboard, LogOut, MessageSquare, UserRound } from "lucide-react";

export const instructorNavigation = [
  { id: "overview", label: "Overview", items: [{ id: "dashboard", label: "Dashboard", path: "/instructor", icon: LayoutDashboard, end: true, available: true }] },
  { id: "teaching", label: "Teaching", items: [
    { id: "courses", label: "My Courses", path: "/instructor/courses", icon: BookOpen, available: true },
    { id: "quizzes", label: "AI Quizzes", path: "/instructor/quizzes", icon: ClipboardCheck, available: true },
    { id: "students", label: "Students", path: "/instructor/students", icon: GraduationCap, available: true },
    { id: "reviews", label: "Reviews", path: "/instructor/reviews", icon: MessageSquare, available: true },
    { id: "earnings", label: "Earnings", path: "/instructor/earnings", icon: ChartNoAxesCombined, available: true },
  ] },
  { id: "account", label: "Account", items: [
    { id: "profile", label: "My Profile", path: "/instructor/profile", icon: UserRound, available: true },
    { id: "logout", label: "Logout", icon: LogOut, action: "logout" },
  ] },
];
