import api from "../../../api/axios"; 

export const getInstructorProfile = () =>
  api.get("/instructor/profile").then((r) => r.data);

export const updateInstructorProfile = (formData) =>
  api
    .post("/instructor/profile", formData, {
      headers: { "Content-Type": "multipart/form-data" },
    })
    .then((r) => r.data);

export const updateInstructorEmail = (payload) =>
  api.put("/instructor/profile/email", payload).then((r) => r.data);

export const updateInstructorPassword = (payload) =>
  api.put("/instructor/profile/password", payload).then((r) => r.data);