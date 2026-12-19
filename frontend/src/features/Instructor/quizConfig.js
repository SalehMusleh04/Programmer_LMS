import { questionTypes } from "../quizTypes.js";

export { questionTypes };
export const quizPath = "/instructor/quizzes";

export function toLocalTime(value) {
  if (!value) return "";
  const date = new Date(value);
  return new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 19);
}

export function canonicalCourseIdForQuiz(quiz) {
  const source = quiz?.quizzable;
  const type = quiz?.quizzable_type;
  const course = type === "course"
    ? source
    : type === "section"
      ? source?.course
      : source?.section?.course;
  const id = course?.canonical_course_id ?? course?.id
    ?? (type === "course" ? source?.id : type === "section" ? source?.course_id : source?.section?.course_id);
  return id == null ? "" : String(id);
}

export function initialConfig(quiz) {
  const source = quiz?.quizzable;
  const type = quiz?.quizzable_type ?? "course";
  return {
    title: quiz?.title ?? "",
    courseId: canonicalCourseIdForQuiz(quiz),
    sectionId: String(type === "section" ? source?.id ?? "" : source?.section_id ?? ""),
    lessonId: type === "lesson" ? String(source?.id ?? "") : "",
    quizzable_type: type,
    difficulty: quiz?.difficulty ?? "medium",
    question_types: quiz?.question_types ?? { mcq: 6, true_false: 4 },
    programming_language: quiz?.programming_language ?? "",
    total_marks: quiz?.total_marks ?? 100,
    pass_score: quiz?.pass_score ?? 60,
    duration_minutes: quiz?.duration_minutes ?? 30,
    max_attempts: quiz?.max_attempts ?? 1,
    requires_review: quiz?.requires_review ?? false,
    available_from: toLocalTime(quiz?.available_from),
    available_until: toLocalTime(quiz?.available_until),
  };
}

export function distribution(counts) {
  const types = {};
  let total = 0;
  for (const key of Object.keys(questionTypes)) {
    const count = Number(counts[key] || 0);
    if (count > 0) {
      types[key] = count;
      total += count;
    }
  }
  const needsLanguage = Object.keys(types).some(key => key !== "mcq" && key !== "true_false");
  return { types, total, needsLanguage };
}

export function resolveQuizTarget(form, courses = [], sources = null) {
  const course = courses.find(item => String(item.id) === String(form.courseId));
  if (!course || !course.quiz_source_editable) {
    throw new Error("Choose a course version that is editable before selecting a quiz source.");
  }

  const canonicalCourseId = Number(course.id);
  const workspaceCourseId = Number(course.quiz_source_id ?? course.id);
  if (!Number.isSafeInteger(canonicalCourseId) || !Number.isSafeInteger(workspaceCourseId)) {
    throw new Error("The selected course source is unavailable. Reload the course list and try again.");
  }

  let targetId;
  if (form.quizzable_type === "course") {
    targetId = workspaceCourseId;
  } else {
    if (!sources
      || String(sources.course_id) !== String(canonicalCourseId)
      || String(sources.quiz_source_id) !== String(workspaceCourseId)) {
      throw new Error("Course sections are still loading or no longer match the selected course. Try again.");
    }

    const section = sources.sections?.find(item => String(item.id) === String(form.sectionId));
    if (!section) throw new Error("Choose a section from the selected course version.");
    if (form.quizzable_type === "section") {
      targetId = Number(section.id);
    } else if (form.quizzable_type === "lesson") {
      const lesson = section.lessons?.find(item => String(item.id) === String(form.lessonId));
      if (!lesson) throw new Error("Choose a lesson from the selected section.");
      targetId = Number(lesson.id);
    } else {
      throw new Error("Choose a valid quiz content source.");
    }
  }

  if (!Number.isSafeInteger(targetId) || targetId < 1) {
    throw new Error("Choose a valid quiz content source.");
  }

  return {
    course_id: canonicalCourseId,
    quizzable_type: form.quizzable_type,
    quizzable_id: targetId,
  };
}

export function quizPayload(form, published, courses = [], sources = null) {
  const { types, total } = distribution(form.question_types);
  const iso = value => value ? new Date(value).toISOString() : null;
  const target = resolveQuizTarget(form, courses, sources);
  return {
    title: form.title.trim(),
    ...target,
    difficulty: form.difficulty,
    questions_count: total,
    question_types: types,
    programming_language: form.programming_language.trim() || null,
    total_marks: Number(form.total_marks),
    pass_score: Number(form.pass_score),
    duration_minutes: Number(form.duration_minutes),
    max_attempts: Number(form.max_attempts),
    available_from: iso(form.available_from),
    available_until: iso(form.available_until),
    requires_review: form.requires_review,
    is_published: published,
  };
}
