import api from "../../../api/axios";

const endpoint = "/admin/reviews";
const get = async (path, params, signal) => (await api.get(endpoint + path, { params, signal })).data;
export const listReviews = (filters, signal) => get("", filters, signal);
export const reviewStats = async (scope, signal) => (await get("/statistics", scope, signal)).data;
export const reviewDetails = async (id, signal) => (await get(`/${encodeURIComponent(id)}`, {}, signal)).data;
export const updateVisibility = (id, data) => api.patch(`${endpoint}/${id}/visibility`, data);
export const analyzeReview = (id, operation) => api.post(`${endpoint}/${id}/analysis`, { operation, request_id: crypto.randomUUID() });
