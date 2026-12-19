import { useLocation, Link } from "react-router-dom";
import { Home, ChevronRight } from "lucide-react";
import { motion, useReducedMotion } from "motion/react";

import { instructorNavigation } from "./instructorNavigation";

import "../../admin/styles/admin-breadcrumbs.css";

const navigationItems = instructorNavigation.flatMap((group) => group.items).filter((item) => item.path);

export default function InstructorBreadcrumbs({ detailLabel }) {
    const { pathname } = useLocation();
    const reducedMotion = useReducedMotion();

    const currentPath = pathname.replace(/\/+$/, "");

    const currentItem = navigationItems
        .filter((item) => item.available)
        .filter((item) => {
            if (item.end) {
                return currentPath === item.path;
            }

            return currentPath === item.path || currentPath.startsWith(`${item.path}/`);
        })
        .sort((a, b) => b.path.length - a.path.length)[0];

    if (!currentItem) return null;

    const isNestedPage = currentPath !== currentItem.path;

    const breadcrumbs = [
        {
            label: "Instructor",
            path: "/instructor",
            icon: Home,
        },
        {
            label: currentItem.label,
            path: currentItem.path,
        },
    ];

    if (isNestedPage) {
        breadcrumbs.push({
            label: detailLabel || "Details",
            path: currentPath,
        });
    }

    return (
        <motion.nav
            key={currentPath}
            className="admin-breadcrumbs"
            aria-label="Breadcrumb"
            initial={reducedMotion ? false : { opacity: 0, y: 4 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{
                duration: reducedMotion ? 0 : 0.2,
                ease: "easeOut",
            }}
        >
            <ol className="admin-breadcrumb-list">
                {breadcrumbs.map((item, index) => {
                    const isLast = index === breadcrumbs.length - 1;

                    const Icon = item.icon;

                    return (
                        <li
                            key={`${item.path}-${index}`}
                            className="admin-breadcrumb-item"
                        >
                            {index > 0 && (
                                <ChevronRight
                                    size={12}
                                    className="admin-breadcrumb-separator"
                                    aria-hidden="true"
                                />
                            )}

                            {isLast ? (
                                <span
                                    className="admin-breadcrumb-current"
                                    aria-current="page"
                                >
                                    {item.label}
                                </span>
                            ) : (
                                <Link
                                    to={item.path}
                                    className="admin-breadcrumb-link"
                                >
                                    {Icon && (
                                        <Icon
                                            size={14}
                                            aria-hidden="true"
                                        />
                                    )}

                                    <span>{item.label}</span>
                                </Link>
                            )}
                        </li>
                    );
                })}
            </ol>
        </motion.nav>
    );
}
