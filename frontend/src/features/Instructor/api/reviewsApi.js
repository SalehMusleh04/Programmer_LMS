import api from "../../../api/axios";

export async function fetchInstructorReviews({ courseId, ...filters } = {}, signal) {
  const params = { ...filters, course_id: courseId };
  const { data } = await api.get("/instructor/reviews", { params, signal });
  return data;
}
