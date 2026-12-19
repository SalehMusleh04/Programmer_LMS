import api from "../../../api/axios";

export function fetchCourseSubmissions(params, signal) {
  return api.get("/admin/course-submissions", { params, signal }).then(({ data }) => data);
}

export function fetchCourseSubmission(id, signal) {
  return api.get(`/admin/course-submissions/${id}`, { signal }).then(({ data }) => data);
}

export function approveCourseSubmission(id) {
  return api.post(`/admin/course-submissions/${id}/approve`).then(({ data }) => data);
}

export function rejectCourseSubmission(id, reason) {
  return api.post(`/admin/course-submissions/${id}/reject`, { reason }).then(({ data }) => data);
}

export async function downloadSubmissionResource(submissionId, resource) {
  const { data } = await api.get(`/admin/course-submissions/${submissionId}/resources/${resource.id}/download`, { responseType: "blob" });
  const url = URL.createObjectURL(data);
  const anchor = document.createElement("a");
  anchor.href = url;
  anchor.download = resource.filename || resource.title;
  anchor.click();
  setTimeout(() => URL.revokeObjectURL(url), 30000);
}
