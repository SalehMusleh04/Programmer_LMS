import test from "node:test";
import assert from "node:assert/strict";
import { canonicalCourseIdForQuiz, initialConfig, resolveQuizTarget } from "../../src/features/Instructor/quizConfig.js";

const courses = [
  { id: 7, quiz_source_id: 7, quiz_source_editable: true },
  { id: 8, quiz_source_id: 8, quiz_source_editable: true },
];
const sources = {
  course_id: 7,
  quiz_source_id: 7,
  sections: [{ id: 207, lessons: [{ id: 97, title: "Lesson" }] }],
};

test("course quiz target sends the original canonical course id", () => {
  assert.deepEqual(resolveQuizTarget({ courseId: "7", quizzable_type: "course" }, courses), {
    course_id: 7,
    quizzable_type: "course",
    quizzable_id: 7,
  });
});

test("section and lesson targets must come from the selected workspace source list", () => {
  assert.equal(resolveQuizTarget({ courseId: "7", quizzable_type: "section", sectionId: "207" }, courses, sources).quizzable_id, 207);
  assert.equal(resolveQuizTarget({ courseId: "7", quizzable_type: "lesson", sectionId: "207", lessonId: "97" }, courses, sources).quizzable_id, 97);
  assert.throws(() => resolveQuizTarget({ courseId: "7", quizzable_type: "section", sectionId: "9" }, courses, sources), /Choose a section/);
  assert.throws(() => resolveQuizTarget({ courseId: "8", quizzable_type: "section", sectionId: "207" }, courses, sources), /no longer match/);
});

test("lesson ID 97 is sent unchanged and is never combined with another ID", () => {
  const lessonSources = {
    course_id: 7,
    quiz_source_id: 7,
    sections: [{ id: 42, lessons: [{ id: 97, title: "Lesson 97" }] }],
  };
  assert.deepEqual(resolveQuizTarget({
    courseId: "7", quizzable_type: "lesson", sectionId: "42", lessonId: "97",
  }, courses, lessonSources), {
    course_id: 7, quizzable_type: "lesson", quizzable_id: 97,
  });
});

test("editing section and lesson quizzes preselects the canonical course id", () => {
  const sectionQuiz = { quizzable_type: "section", quizzable: { id: 207, course_id: 107, course: { id: 107, canonical_course_id: 7 } } };
  const lessonQuiz = { quizzable_type: "lesson", quizzable: { id: 307, section_id: 207, section: { id: 207, course_id: 107, course: { id: 107, canonical_course_id: 7 } } } };
  assert.equal(canonicalCourseIdForQuiz(sectionQuiz), "7");
  assert.equal(initialConfig(sectionQuiz).courseId, "7");
  assert.equal(initialConfig(lessonQuiz).courseId, "7");
});
