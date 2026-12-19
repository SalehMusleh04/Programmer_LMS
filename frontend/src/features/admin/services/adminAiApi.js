import api from "../../../api/axios";

const request = async (method, path, options) => (await api.request({ method, url: `/admin/ai${path}`, ...options })).data.data;
export const getConnection = (signal) => request("get", "/connection", { signal });
export const saveConnection = (api_key) => request("put", "/connection", { data: { api_key } });
export const testConnection = (api_key) => request("post", "/connection/test", { data: api_key ? { api_key } : {} });
export const getModels = (signal) => request("get", "/models", { signal });
export const getModeration = (signal) => request("get", "/review-moderation", { signal });
export const saveModeration = (data) => request("put", "/review-moderation", { data });
export const testPrompt = (data) => request("post", "/review-moderation/test-prompt", { data });
export const getUsage = (range, signal) => request("get", "/review-moderation/usage", { params: { range }, signal });
