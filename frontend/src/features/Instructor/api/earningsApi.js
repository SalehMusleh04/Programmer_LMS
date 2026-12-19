import api from "../../../api/axios";

export function fetchInstructorEarnings(params, signal) {
  return api.get("/instructor/earnings", { params, signal }).then(({ data }) => data);
}
