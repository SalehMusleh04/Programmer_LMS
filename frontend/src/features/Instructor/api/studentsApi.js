import api from "../../../api/axios";

export async function fetchInstructorStudents({ courseId, ...filters } = {}, signal) {
  const params = { ...filters, course_id: courseId };
  const { data } = await api.get("/instructor/students", { params, signal });
  return data;
}
