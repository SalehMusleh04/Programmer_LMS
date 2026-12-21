import api from "../../../api/axios";

const root = "/instructor/quizzes";
const dataOf = (response) => response.data;

export async function getCourses(signal) {
  const courses = [];
  let page = 1;
  // The instructor catalog is paginated independently of the quiz list.
  while (true) {
    const { data } = await api.get("/instructor/courses", { params: { page, sort: "title" }, signal });
    // Course revision copies are implementation records; let instructors choose
    // the canonical course once, then resolve quiz placement to its active tree.
    courses.push(...data.courses.data.filter(course => !course.canonical_course_id));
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

export function listAttempts(key, signal) {
  const [quizId, page] = key.split(":");
  return api.get(root + "/" + quizId + "/attempts", { params: { page }, signal, timeout: 15000 }).then(dataOf);
}

const attemptPath = (quizId, attemptId) => root + "/" + quizId + "/attempts/" + attemptId;

export function getGrading(quizId, attemptId, signal) {
  return api.get(attemptPath(quizId, attemptId) + "/grading", { signal, timeout: 15000 }).then(dataOf);
}

export function retryGrading(quizId, attemptId) {
  return api.post(attemptPath(quizId, attemptId) + "/grading/retry", {}, { timeout: 15000 }).then(dataOf);
}

export function getReview(quizId, attemptId, signal) {
  return api.get(attemptPath(quizId, attemptId) + "/review", { signal, timeout: 20000 }).then(dataOf);
}

export function saveReview(quizId, attemptId, updates) {
  return api.patch(attemptPath(quizId, attemptId) + "/review", updates, { timeout: 20000 }).then(dataOf);
}

export function approveReview(quizId, attemptId, version) {
  return api.post(attemptPath(quizId, attemptId) + "/review/approve", { version }, { timeout: 20000 }).then(dataOf);
}

export function publishReview(quizId, attemptId, version) {
  return api.post(attemptPath(quizId, attemptId) + "/review/publish", { version }, { timeout: 20000 }).then(dataOf);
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

export function publishQuiz(id, isPublished, blueprintReviewed = false) {
  return api.patch(root + "/" + id + "/publication", {
    is_published: isPublished,
    ...(isPublished ? { blueprint_reviewed: blueprintReviewed } : {}),
  }).then(dataOf);
}

export function deleteQuiz(id) {
  return api.delete(root + "/" + id);
}
