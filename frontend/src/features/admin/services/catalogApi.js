import api from "../../../api/axios";
import { downloadAdminCsv } from "./usersApi";

export function catalogParams(filters) {
    return Object.fromEntries(Object.entries(filters).flatMap(([key, value]) => {
        const normalized = typeof value === "string" ? value.trim() : value;
        return normalized === "" ? [] : [[key, normalized]];
    }));
}

export async function listCatalog(scope, filters, signal) {
    const { data } = await api.get(`/admin/${scope}`, { params: catalogParams(filters), signal });
    return data;
}

export function downloadCatalog(scope, filters) {
    const params = catalogParams(filters);
    delete params.page;
    delete params.per_page;
    return downloadAdminCsv(scope, params);
}

export async function getCatalog(scope, path, signal) {
    const { data } = await api.get(`/admin/${scope}/${encodeURIComponent(path)}`, { signal });
    return data.data;
}

export function saveCategory(id, name) {
    return id ? api.patch(`/admin/categories/${id}`, { name }) : api.post("/admin/categories", { name });
}

export function deleteCategory(id) {
    return api.delete(`/admin/categories/${id}`);
}

export function unpublishCourse(id) {
    return api.patch(`/admin/courses/${id}/unpublish`);
}
