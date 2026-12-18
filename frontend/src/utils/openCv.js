import api from "../api/axios";

export async function openCv(applicationId) {
  const res = await api.get(`/instructor-applications/${applicationId}/cv`, { responseType: "blob" });
  const url = URL.createObjectURL(res.data);
  window.open(url, "_blank");
  setTimeout(() => URL.revokeObjectURL(url), 60_000); // free memory after a minute
}
