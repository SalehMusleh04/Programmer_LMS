import {
    LayoutDashboard,
    Users,
    ClipboardCheck,
    FileCheck2,
    GraduationCap,
    BookOpen,
    LibraryBig,
    Layers,
    MessageSquare,
    CreditCard,
    ChartNoAxesCombined,
    UserRound,
    LogOut,
} from "lucide-react";

export const adminNavigation = [
    {
        id: "overview",
        label: "Overview",
        items: [
            {
                id: "dashboard",
                label: "Dashboard",
                path: "/admin",
                icon: LayoutDashboard,
                end: true,
                available: true,
            },
        ],
    },
    {
        id: "user-management",
        label: "User Management",
        items: [
            {
                id: "users",
                label: "Users",
                path: "/admin/users",
                icon: Users,
                available: true,
            },
            {
                id: "instructor-applications",
                label: "Instructor Applications",
                path: "/admin/instructor-applications",
                icon: ClipboardCheck,
                available: true,
            },
            {
                id: "instructors",
                label: "Instructors",
                path: "/admin/instructors",
                icon: GraduationCap,
                available: true,
            },
            {
                id: "students",
                label: "Students",
                path: "/admin/students",
                icon: BookOpen,
                available: true,
            },
        ],
    },
    {
        id: "content-management",
        label: "Content Management",
        items: [
            {
                id: "courses",
                label: "Courses",
                path: "/admin/courses",
                icon: LibraryBig,
                available: true,
            },
            {
                id: "course-submissions",
                label: "Course Submissions",
                path: "/admin/course-submissions",
                icon: FileCheck2,
                available: true,
            },
            {
                id: "categories",
                label: "Categories",
                path: "/admin/categories",
                icon: Layers,
                available: true,
            },
            {
                id: "reviews",
                available: true,
                label: "Reviews",
                path: "/admin/reviews",
                icon: MessageSquare,
            },
        ],
    },
    {
        id: "business",
        label: "Business",
        items: [
            {
                id: "payments",
                available: true,
                label: "Payments",
                path: "/admin/payments",
                icon: CreditCard,
            },
            {
                id: "reports",
                label: "Reports",
                path: "/admin/reports",
                icon: ChartNoAxesCombined,
                available: true,
            },
        ],
    },
    {
        id: "account",
        label: "Account",
        items: [
            {
                id: "profile",
                label: "My Profile",
                path: "/admin/profile",
                icon: UserRound,
                available: true,
            },
            {
                id: "logout",
                label: "Logout",
                icon: LogOut,
                action: "logout",
            },
        ],
    },
];
