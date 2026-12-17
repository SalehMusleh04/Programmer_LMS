import api from "../../../api/axios";

export function fetchInstructorOverview(signal) {
  return api.get("/instructor/dashboard", { signal }).then(({ data }) => data);
}
