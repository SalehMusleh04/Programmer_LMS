import api from "../../../api/axios";

const root = "/instructor/quizzes";
const dataOf = (response) => response.data;

export async function getCourses(signal) {
  const courses = [];
  let page = 1;
  // The instructor catalog is paginated independently of the quiz list.
  while (true) {
    const { data } = await api.get("/instructor/courses", { params: { page, sort: "title" }, signal });
    courses.push(...data.courses.data);
    if (page >= data.courses.last_page) return courses;
    page++;
  }
}

export function getSources(courseId, signal) {
  return api.get("/instructor/courses/" + courseId + "/quiz-sources", { signal }).then(dataOf);
}

export function listQuizzes(params, signal) {
  return api.get(root, { params, signal }).then(dataOf);
}

export function getQuiz(id, signal) {
  return api.get(root + "/" + id, { signal }).then(dataOf);
}

export function getBlueprint(id, signal) {
  return api.get(root + "/" + id + "/blueprint", { signal }).then(dataOf);
}

export function generateBlueprint(id, regenerate) {
  return api.post(root + "/" + id + "/blueprint", { regenerate }, { timeout: 60000 }).then(dataOf);
}

export function saveQuiz(id, config) {
  return (id ? api.put(root + "/" + id, config) : api.post(root, config)).then(dataOf);
}

export function publishQuiz(id, isPublished) {
  return api.patch(root + "/" + id + "/publication", { is_published: isPublished }).then(dataOf);
}

export function deleteQuiz(id) {
  return api.delete(root + "/" + id);
}
