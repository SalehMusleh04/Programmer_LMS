import api from "../../../api/axios";

export function fetchSubmissionReadiness(courseId, signal) {
  return api.get(`/instructor/courses/${courseId}/submission-readiness`, { signal }).then(({ data }) => data);
}

export function fetchSubmissionHistory(courseId, signal) {
  return api.get(`/instructor/courses/${courseId}/submissions`, { signal }).then(({ data }) => data);
}

export function submitCourseForApproval(courseId) {
  return api.post(`/instructor/courses/${courseId}/submit`).then(({ data }) => data);
}

export function beginCourseRevision(courseId) {
  return api.post(`/instructor/courses/${courseId}/revisions`).then(({ data }) => data);
}
