import api from "../../../api/axios";
import { queryParams } from "../utils/userManagement";

export async function listUsers(filters, signal) {
    const { data } = await api.get("/admin/users", { params: queryParams(filters), signal });
    return data;
}

export async function getUser(id, signal) {
    const { data } = await api.get(`/admin/users/${encodeURIComponent(id)}`, { signal });
    return data.data;
}

export async function getStatistics(signal) {
    const { data } = await api.get("/admin/users/statistics", { signal });
    return data.data;
}

export async function changeUserStatus(id, action) {
    if (!["ban", "unban"].includes(action)) throw new Error("Invalid account action.");
    const { data } = await api.patch(`/admin/users/${encodeURIComponent(id)}/${action}`);
    return data.data;
}

export async function downloadUsers(filters) {
    const response = await api.get("/admin/users/export", {
        params: queryParams(filters, true),
        responseType: "blob",
    });
    // Never download an HTML or JSON error response as a CSV.
    if (!response.headers["content-type"]?.includes("text/csv")) {
        throw new Error("Unexpected export response.");
    }
    const url = URL.createObjectURL(response.data);
    const anchor = document.createElement("a");
    anchor.href = url;
    anchor.download = "athar-users.csv";
    document.body.appendChild(anchor);
    anchor.click();
    anchor.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export function avatarSource(value) {
    if (!value) return null;
    try {
        const base = new URL(api.defaults.baseURL || window.location.origin, window.location.origin);
        const url = new URL(/^https?:\/\//i.test(value) ? value : "/storage/" + value.replace(/^\/+/, ""), base.origin);
        return url.origin === base.origin && ["http:", "https:"].includes(url.protocol) ? url.href : null;
    } catch {
        return null;
    }
}
