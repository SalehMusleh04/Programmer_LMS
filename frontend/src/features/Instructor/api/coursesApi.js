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
