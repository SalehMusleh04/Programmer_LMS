export const APPLICATION_FILTERS = {
    search: "", status: "", specialization: "", submitted_from: "", submitted_to: "", page: 1, per_page: 15,
};

export const APPLICATION_STATUSES = [
    ["", "All Applications"], ["pending", "Pending"], ["approved", "Approved"], ["rejected", "Rejected"],
];

const filterKeys = Object.keys(APPLICATION_FILTERS);
const exportKeys = filterKeys.filter((key) => key !== "page" && key !== "per_page");

export function applicationParams(filters, keys = filterKeys) {
    return Object.fromEntries(keys.flatMap((key) => {
        const value = typeof filters[key] === "string" ? filters[key].trim() : filters[key];
        return value === "" || value == null ? [] : [[key, value]];
    }));
}

export function applicationExportParams(filters) {
    return applicationParams(filters, exportKeys);
}

export function canReview(application, admin) {
    return application?.status === "pending" && application.user?.role === "instructor"
        && admin?.role === "admin" && admin.status === "active";
}

export function rejectionError(reason) {
    if (!reason.trim()) return "A rejection reason is required.";
    if (Array.from(reason.trim()).length > 2000) return "The rejection reason must not exceed 2000 characters.";
    return "";
}

export function professionalUrl(value) {
    try {
        const url = new URL(value);
        return ["http:", "https:"].includes(url.protocol) ? url.href : null;
    } catch {
        return null;
    }
}

export async function validatePdf(blob, contentType) {
    if (contentType?.split(";")[0].trim().toLowerCase() !== "application/pdf"
        || await blob.slice(0, 5).text() !== "%PDF-") {
        throw new Error("The CV is not a valid PDF.");
    }
    return blob;
}

export function cvObjectUrl(blob, signal, browserUrl = URL) {
    signal.throwIfAborted();
    const url = browserUrl.createObjectURL(blob);
    signal.addEventListener("abort", () => browserUrl.revokeObjectURL(url), { once: true });
    return url;
}
