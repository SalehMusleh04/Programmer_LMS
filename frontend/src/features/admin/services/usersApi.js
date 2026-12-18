import api from "../../../api/axios";
import { queryParams } from "../utils/userManagement";

export async function listUsers(filters, signal, scope = "users") {
    const { data } = await api.get(`/admin/${scope}`, { params: queryParams(filters), signal });
    return data;
}

export async function getUser(id, signal, scope = "users", pages) {
    const { data } = await api.get(`/admin/${scope}/${encodeURIComponent(id)}`, { signal, params: { pages } });
    return data.profile ? { ...data.data, profile: data.profile } : data.data;
}

export async function getStatistics(signal, scope = "users") {
    const { data } = await api.get(`/admin/${scope}/statistics`, { signal });
    return data.data;
}

export async function changeUserStatus(id, action, scope = "users") {
    if (!["ban", "unban"].includes(action)) throw new Error("Invalid account action.");
    const { data } = await api.patch(`/admin/${scope}/${encodeURIComponent(id)}/${action}`);
    return data.data;
}

export function downloadUsers(filters, scope = "users") {
    return downloadAdminCsv(scope, queryParams(filters, true));
}

export async function downloadAdminCsv(scope, params) {
    const response = await api.get(`/admin/${scope}/export`, {
        params,
        responseType: "blob",
    });
    // Never download an HTML or JSON error response as a CSV.
    if (!response.headers["content-type"]?.includes("text/csv")) {
        throw new Error("Unexpected export response.");
    }
    const url = URL.createObjectURL(response.data);
    const anchor = document.createElement("a");
    anchor.href = url;
    anchor.download = `athar-${scope}.csv`;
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
