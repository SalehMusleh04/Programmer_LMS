import api from "../../../api/axios";
import { applicationExportParams, applicationParams, validatePdf } from "../utils/instructorApplications";

const base = "/admin/instructor-applications";
const applicationPath = (id) => `${base}/${encodeURIComponent(id)}`;

export async function listApplications(filters, signal) {
    const { data } = await api.get(base, { params: applicationParams(filters), signal });
    return data;
}

export async function getApplicationStatistics(signal) {
    const { data } = await api.get(`${base}/statistics`, { signal });
    return data.data;
}

export async function getApplicationSpecializations(signal) {
    const { data } = await api.get(`${base}/specializations`, { signal });
    return data.data;
}

export async function downloadApplications(filters) {
    const { data, headers } = await api.get(`${base}/export`, {
        params: applicationExportParams(filters), responseType: "blob",
    });

    if (headers["content-type"]?.split(";")[0].trim().toLowerCase() !== "text/csv") {
        throw new Error("Unexpected export response.");
    }

    const url = URL.createObjectURL(data);
    const link = document.createElement("a");
    link.href = url;
    link.download = "athar-instructor-applications.csv";
    document.body.appendChild(link);
    try {
        link.click();
    } finally {
        link.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    }
}

export async function getApplication(id, page, signal) {
    const { data } = await api.get(applicationPath(id), { params: { history_page: page }, signal });
    return data;
}

export async function reviewApplication(id, action, reason) {
    const { data } = await api.patch(`${applicationPath(id)}/${action}`, action === "reject" ? { admin_note: reason } : undefined);
    return data;
}

export async function getApplicationCv(id, signal) {
    const { data, headers } = await api.get(`/instructor-applications/${encodeURIComponent(id)}/cv`, {
        responseType: "blob", signal,
    });
    return validatePdf(data, headers["content-type"]);
}
