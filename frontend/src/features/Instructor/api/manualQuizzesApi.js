import api from "../../../api/axios";

const root = "/instructor/manual-quizzes";
const dataOf = response => response.data;

export function listManualQuizzes(signal) {
  return api.get(root, { signal }).then(dataOf);
}

export function getManualQuiz(id, signal) {
  return api.get(root + "/" + id, { signal }).then(dataOf);
}

export function saveManualQuiz(id, payload) {
  return (id ? api.put(root + "/" + id, payload) : api.post(root, payload)).then(dataOf);
}

export function deleteManualQuiz(id) {
  return api.delete(root + "/" + id);
}

export function setManualQuizPublished(id, isPublished) {
  return api.patch(root + "/" + id + "/publication", { is_published: isPublished }).then(dataOf);
}
