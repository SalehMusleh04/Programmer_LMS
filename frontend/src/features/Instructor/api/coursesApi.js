import api from "../../../api/axios";

export function fetchInstructorCourses(params, signal) {
  return api.get("/instructor/courses", { params, signal }).then(({ data }) => data);
}
