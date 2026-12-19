import api from "../../../api/axios";
import { downloadAdminCsv } from "./usersApi";

const get = async (path, params, signal) => (await api.get(`/admin/payments${path}`, { params, signal })).data;
export const listPayments = (filters, signal) => get("", filters, signal);
export const paymentStats = async (scope, signal) => (await get("/statistics", scope, signal)).data;
export const paymentDetails = async (id, signal) => (await get(`/${encodeURIComponent(id)}`, {}, signal)).data;
export const paymentCourses = async (search, course, signal) => (await get("/course-options", { search, course_id: course }, signal)).data;
export const exportPayments = (filters) => downloadAdminCsv("payments", filters);
