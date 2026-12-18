export const DEFAULT_FILTERS = {
    search: "", role: "", status: "", registered_from: "", registered_to: "", page: 1, per_page: 15,
};

export const ROLES = [
    ["", "All Users"], ["student", "Students"], ["instructor", "Instructors"], ["admin", "Admins"],
];

export const STATUSES = [
    ["", "All statuses"], ["active", "Active"], ["pending", "Pending"], ["banned", "Banned"],
];

export function queryParams(filters, exportOnly = false) {
    const fields = ["search", "role", "status", "registered_from", "registered_to", "min_rating"];
    if (!exportOnly) fields.push("page", "per_page");
    return Object.fromEntries(fields.flatMap((key) => {
        const value = typeof filters[key] === "string" ? filters[key].trim() : filters[key];
        return value === "" || value == null ? [] : [[key, value]];
    }));
}

export function dateRangeError(filters) {
    return filters.registered_from && filters.registered_to && filters.registered_from > filters.registered_to
        ? "End date must be on or after the start date."
        : "";
}

export function accountAction(user) {
    if (!user || !["student", "instructor"].includes(user.role)) return null;
    return user.status === "banned" ? "unban" : ["active", "pending"].includes(user.status) ? "ban" : null;
}

export function formatDate(value) {
    if (!value) return "—";
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? "—" : new Intl.DateTimeFormat("en-US", {
        year: "numeric", month: "short", day: "numeric", timeZone: "UTC",
    }).format(date);
}

export function titleCase(value) {
    return value ? value[0].toUpperCase() + value.slice(1) : "—";
}

export function percent(part, total) {
    return total > 0 ? Math.round((part / total) * 100) : 0;
}

export function errorMessage(error) {
    const status = error?.response?.status;
    if (status === 401) return "Your session has expired. Please sign in again.";
    if (status === 403) return "You do not have permission to perform this action.";
    if (status === 404) return "The requested record or endpoint is unavailable.";
    if (status === 409) return "The account status changed. Please try again.";
    if (status === 422) return "Check the search and filter values.";
    if (status === 429) return "Too many requests. Please try again shortly.";
    return "Something went wrong. Please try again.";
}
