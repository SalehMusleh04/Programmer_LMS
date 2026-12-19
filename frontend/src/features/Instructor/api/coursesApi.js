import api from "../../../api/axios";

export function fetchInstructorCourses(params, signal) {
  return api.get("/instructor/courses", { params, signal }).then(({ data }) => data);
}

export function fetchCategories(signal) {
  return api.get("/categories", { signal }).then(({ data }) => data);
}

export function fetchCourse(courseId, signal) {
  return api.get("/instructor/courses/" + courseId, { signal }).then(({ data }) => data);
}

export function createCourse(payload) {
  return api.post("/instructor/courses", payload).then(({ data }) => data);
}

export function updateCourse(courseId, payload) {
  return api.put("/instructor/courses/" + courseId, payload).then(({ data }) => data);
}
export function deleteCourse(courseId) { return api.delete("/instructor/courses/" + courseId); }
export function archiveCourse(courseId) { return api.post("/instructor/courses/" + courseId + "/archive").then(({ data }) => data); }
export function uploadCourseThumbnail(courseId, file, onProgress) { const data = new FormData(); data.append('thumbnail', file); return api.post("/instructor/courses/" + courseId + "/thumbnail", data, { onUploadProgress: (event) => { if (event.total) onProgress?.(Math.round((event.loaded / event.total) * 100)); } }).then(({ data: result }) => result); }
export const fetchCurriculum = (id, signal) => api.get(`/instructor/courses/${id}/curriculum`, { signal }).then(({ data }) => data);
export const createSection = (id, title) => api.post(`/instructor/courses/${id}/sections`, { title }).then(({ data }) => data);
export const updateSection = (id, title) => api.patch(`/instructor/sections/${id}`, { title }).then(({ data }) => data);
export const deleteSection = (id) => api.delete(`/instructor/sections/${id}`);
export const reorderSections = (id, section_ids) => api.patch(`/instructor/courses/${id}/sections/order`, { section_ids }).then(({ data }) => data);
export const createLesson = (id, payload) => api.post(`/instructor/sections/${id}/lessons`, payload).then(({ data }) => data);
export const updateLesson = (id, payload) => api.patch(`/instructor/lessons/${id}`, payload).then(({ data }) => data);
export const deleteLesson = (id) => api.delete(`/instructor/lessons/${id}`);
export const reorderLessons = (id, lesson_ids) => api.patch(`/instructor/sections/${id}/lessons/order`, { lesson_ids }).then(({ data }) => data);
export const fetchProjects = (id, signal) => api.get(`/instructor/courses/${id}/projects`, { signal }).then(({ data }) => data);
export const createProject = (id, data) => api.post(`/instructor/courses/${id}/projects`, data).then(({ data: result }) => result);
export const updateProject = (courseId, projectId, data) => api.patch(`/instructor/courses/${courseId}/projects/${projectId}`, data).then(({ data: result }) => result);
export const deleteProject = (courseId, projectId) => api.delete(`/instructor/courses/${courseId}/projects/${projectId}`);
