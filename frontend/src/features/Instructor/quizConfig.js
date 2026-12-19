export const quizPath = "/instructor/quizzes";

export const questionTypes = {
  mcq: "Multiple choice",
  true_false: "True or false",
  predict_output: "Predict code output",
  fill_code: "Fill in the code",
  write_code: "Write code",
  debug_code: "Debug the code",
  arrange_blocks: "Arrange code blocks",
};

export function toLocalTime(value) {
  if (!value) return "";
  const date = new Date(value);
  return new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 19);
}

export function initialConfig(quiz) {
  const source = quiz?.quizzable;
  const type = quiz?.quizzable_type ?? "course";
  return {
    title: quiz?.title ?? "",
    courseId: String(source?.section?.course?.canonical_course_id ?? source?.section?.course_id ?? source?.canonical_course_id ?? source?.course_id ?? source?.id ?? ""),
    sectionId: String(type === "section" ? source.id : source?.section_id ?? ""),
    lessonId: type === "lesson" ? String(source.id) : "",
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

export function quizPayload(form, published, courses = []) {
  const { types, total } = distribution(form.question_types);
  const iso = value => value ? new Date(value).toISOString() : null;
  return {
    title: form.title.trim(),
    quizzable_type: form.quizzable_type,
    quizzable_id: Number(form.quizzable_type === "course"
      ? courses.find(course => String(course.id) === String(form.courseId))?.quiz_source_id ?? form.courseId
      : form[form.quizzable_type + "Id"]),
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
