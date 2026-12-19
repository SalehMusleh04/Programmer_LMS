import { useState } from "react";
import { useNavigate } from "react-router-dom";
import { getSources, saveQuiz } from "../api/quizzesApi";
import { errorMessage, useAIQuiz } from "../hooks/useAIQuiz";
import {
  distribution,
  initialConfig,
  questionTypes,
  quizPath,
  quizPayload,
} from "../quizConfig";
import Icon from "./InstructorIcon";
import { LoadState, QuizBack, SectionTitle, Summary } from "./QuizUI";

function Choices({ label, values, value, onChange }) {
  return (
    <fieldset className="q-choices">
      <legend>{label}</legend>
      <div>
        {values.map((option) => (
          <label key={option}>
            <input
              type="radio"
              name={label}
              value={option}
              checked={option === value}
              onChange={() => onChange(option)}
            />
            <span>{option}</span>
          </label>
        ))}
      </div>
    </fieldset>
  );
}

function SourceSelect({ label, items, value, onChange }) {
  return (
    <label className="q-field">
      {label}
      <select required value={value} onChange={(e) => onChange(e.target.value)}>
        <option value="">Choose a {label.toLowerCase()}</option>
        {items.map((item) => (
          <option
            key={item.id}
            value={item.id}
            disabled={item.quiz_source_editable === false}
          >
            {item.title}
            {item.quiz_source_editable === false
              ? " Â· start a revision to edit"
              : ""}
          </option>
        ))}
      </select>
      {!items.length && <small>No {label.toLowerCase()}s available.</small>}
    </label>
  );
}

function QuestionMix({ counts, onChange }) {
  return (
    <div className="q-mix">
      {Object.entries(questionTypes).map(([key, label]) => {
        const value = counts[key] ?? 0;
        const set = (count) => onChange({ ...counts, [key]: count });
        return (
          <div key={key}>
            <label htmlFor={"count-" + key}>{label}</label>
            <div className="q-stepper">
              <button
                type="button"
                aria-label={"Decrease " + label}
                disabled={value <= 0}
                onClick={() => set(Number(value) - 1)}
              >
                <Icon name="minus" size={15} />
              </button>
              <input
                id={"count-" + key}
                type="number"
                min="0"
                max="100"
                inputMode="numeric"
                value={value}
                onChange={(e) => set(e.target.value)}
                onBlur={() => set(Number(value))}
              />
              <button
                type="button"
                aria-label={"Increase " + label}
                disabled={value >= 100}
                onClick={() => set(Number(value) + 1)}
              >
                <Icon name="plus" size={15} />
              </button>
            </div>
          </div>
        );
      })}
    </div>
  );
}

export default function QuizForm({ quiz, courses }) {
  const [form, setForm] = useState(() => initialConfig(quiz));
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");
  const navigate = useNavigate();
  const type = form.quizzable_type;
  const sources = useAIQuiz(
    getSources,
    type !== "course" && form.courseId ? form.courseId : null,
  );
  const sections = sources.data?.sections ?? [];
  const selectedCourse = courses.data?.find(
    (course) => String(course.id) === form.courseId,
  );
  const quizSourceCourseId =
    quiz?.quizzable_type === "course"
      ? quiz.quizzable?.id
      : quiz?.quizzable_type === "section"
        ? quiz.quizzable?.course_id
        : quiz?.quizzable?.section?.course_id;
  const quizSourceEditable =
    Boolean(selectedCourse?.quiz_source_editable) &&
    (!quiz ||
      Number(quizSourceCourseId) === Number(selectedCourse.quiz_source_id));
  // New quizzes must remain usable before the instructor picks a course.
  // Existing quizzes stay locked if their source is not the current editable revision.
  const quizFormLocked = Boolean(quiz) && !quizSourceEditable;
  const section = sections.find((item) => String(item.id) === form.sectionId);
  const { total, needsLanguage } = distribution(form.question_types);
  const invalidCount = total < 1 || total > 100;
  const invalidDates =
    form.available_from &&
    form.available_until &&
    new Date(form.available_until) <= new Date(form.available_from);
  const locked = quiz?.attempts_count > 0;

  function change(fields) {
    setError("");
    setForm((current) => ({ ...current, ...fields }));
  }

  function input(key) {
    return {
      name: key,
      value: form[key],
      onChange: (e) => change({ [key]: e.target.value }),
    };
  }

  async function submit(event) {
    event.preventDefault();
    if (saving || invalidCount || invalidDates) return;
    const published =
      event.nativeEvent.submitter?.value === "publish" ||
      Boolean(quiz?.is_published);
    const payload = quizPayload(form, published, courses.data || []);
    if (!payload.title) return setError("Enter a quiz title.");
    if (needsLanguage && !payload.programming_language)
      return setError("Select a programming language.");
    if (
      published &&
      payload.available_until &&
      new Date(payload.available_until) <= new Date()
    ) {
      return setError(
        "The closing time must be in the future to publish this quiz.",
      );
    }
    setSaving(true);
    setError("");
    try {
      const saved = await saveQuiz(quiz?.id, payload);
      navigate(quizPath + "/" + saved.id, {
        replace: true,
        state: {
          notice: quiz
            ? "Changes saved."
            : published
              ? "Quiz published."
              : "Draft saved.",
        },
      });
    } catch (err) {
      setError(errorMessage(err));
      setSaving(false);
    }
  }

  const unavailable =
    !courses.data?.length ||
    sources.loading ||
    sources.error ||
    !quizSourceEditable;
  return (
    <>
      <QuizBack id={quiz?.id} />
      <div className="q-heading">
        <div>
          <h1>{quiz ? "Edit quiz" : "Create quiz"}</h1>
          <p>
            Choose the source material and set the rules for each student
            attempt.
          </p>
        </div>
      </div>
      <LoadState request={courses} />
      {courses.data?.length === 0 && (
        <p className="q-alert">
          You need a course before you can create a quiz.
        </p>
      )}
      {courses.data?.length > 0 && (
        <form className="q-columns" onSubmit={submit}>
          <fieldset className="q-stack" disabled={saving || quizFormLocked}>
            <section className="q-panel q-pad">
              <SectionTitle icon="book">Quiz basics</SectionTitle>
              <label className="q-field">
                Quiz title
                <input
                  required
                  maxLength={255}
                  placeholder="e.g. Python fundamentals"
                  {...input("title")}
                />
              </label>
              <fieldset className="q-stack compact" disabled={locked}>
                <SourceSelect
                  label="Course"
                  value={form.courseId}
                  items={courses.data}
                  onChange={(courseId) =>
                    change({ courseId, sectionId: "", lessonId: "" })
                  }
                />
                {!selectedCourse && !quiz && (
                  <p className="q-help">
                    Choose an editable course to configure this quiz.
                  </p>
                )}
                {selectedCourse && !quizSourceEditable && (
                  <p className="q-help">
                    Start or resume a course revision before adding quizzes.
                    Existing quizzes stay with their original version and cannot
                    be edited through another version.
                  </p>
                )}
                <Choices
                  label="Content source"
                  values={["course", "section", "lesson"]}
                  value={type}
                  onChange={(quizzable_type) => change({ quizzable_type })}
                />
                <LoadState request={sources} />
                {sources.data && (
                  <div className="q-fields">
                    <SourceSelect
                      label="Section"
                      value={form.sectionId}
                      items={sections}
                      onChange={(sectionId) =>
                        change({ sectionId, lessonId: "" })
                      }
                    />
                    {type === "lesson" && section && (
                      <SourceSelect
                        label="Lesson"
                        value={form.lessonId}
                        items={section.lessons}
                        onChange={(lessonId) => change({ lessonId })}
                      />
                    )}
                  </div>
                )}
              </fieldset>
              {locked && (
                <p className="q-help">
                  The source is locked because this quiz has student attempts.
                </p>
              )}
              <Choices
                label="Difficulty"
                values={["easy", "medium", "hard"]}
                value={form.difficulty}
                onChange={(difficulty) => change({ difficulty })}
              />
            </section>
            <section className="q-panel q-pad">
              <SectionTitle icon="list">Question mix</SectionTitle>
              <p className="q-help">
                Set the count for each type. Leave a type at zero to exclude it.
              </p>
              <QuestionMix
                counts={form.question_types}
                onChange={(question_types) => change({ question_types })}
              />
              <div className="q-total" aria-live="polite">
                Total questions <strong>{total}</strong>
              </div>
              {invalidCount && (
                <p role="alert" className="q-alert">
                  Choose between 1 and 100 questions in total.
                </p>
              )}
              <label className="q-field">
                Programming language{!needsLanguage && " (optional)"}
                <input
                  list="quiz-languages"
                  required={needsLanguage}
                  placeholder="Select or type a language"
                  maxLength={64}
                  {...input("programming_language")}
                />
              </label>
              <datalist id="quiz-languages">
                {[
                  "Python",
                  "JavaScript",
                  "Java",
                  "PHP",
                  "C",
                  "C++",
                  "C#",
                  "TypeScript",
                  "Go",
                  "Ruby",
                ].map((lang) => (
                  <option value={lang} key={lang} />
                ))}
              </datalist>
            </section>
            <section className="q-panel q-pad">
              <SectionTitle icon="sliders">Scoring &amp; attempts</SectionTitle>
              <div className="q-fields">
                {[
                  ["total_marks", "Total marks", 1, 999999],
                  ["pass_score", "Passing score (%)", 0, 100],
                  ["duration_minutes", "Duration (minutes)", 1, 1440],
                  ["max_attempts", "Max attempts", 1, 100],
                ].map(([key, label, min, max]) => (
                  <label key={key} className="q-field">
                    {label}
                    <input
                      required
                      type="number"
                      inputMode="numeric"
                      min={min}
                      max={max}
                      {...input(key)}
                    />
                  </label>
                ))}
              </div>
              <label className="q-review">
                <input
                  type="checkbox"
                  checked={form.requires_review}
                  onChange={(e) =>
                    change({ requires_review: e.target.checked })
                  }
                />
                <span>
                  Review results before release
                  <small>
                    Students must wait for your approval to see their results.
                  </small>
                </span>
              </label>
            </section>
            <section className="q-panel q-pad">
              <SectionTitle icon="calendar">Availability</SectionTitle>
              <p className="q-help">
                Optional dates in{" "}
                {Intl.DateTimeFormat().resolvedOptions().timeZone}. Leave both
                blank for access whenever published.
              </p>
              <div className="q-fields">
                <label className="q-field">
                  Opens
                  <input
                    type="datetime-local"
                    step="1"
                    {...input("available_from")}
                  />
                </label>
                <label className="q-field">
                  Closes
                  <input
                    type="datetime-local"
                    step="1"
                    {...input("available_until")}
                  />
                </label>
              </div>
              {invalidDates && (
                <p role="alert" className="q-alert">
                  Closing time must be after opening time.
                </p>
              )}
            </section>
          </fieldset>
          <aside className="q-panel q-pad q-preview" aria-label="Quiz summary">
            <SectionTitle icon="quiz">Quiz summary</SectionTitle>
            <Summary
              rows={[
                ["Questions", total],
                ["Difficulty", form.difficulty],
                ["Duration", (form.duration_minutes || 0) + " min"],
                ["Total marks", form.total_marks || 0],
                ["Passing score", (form.pass_score || 0) + "%"],
                ["Max attempts", form.max_attempts || 0],
                [
                  "Results",
                  form.requires_review ? "After review" : "Automatic",
                ],
              ]}
            />
            {error && (
              <p className="q-alert" role="alert">
                {error}
              </p>
            )}
            {invalidCount && (
              <p className="q-alert">
                Adjust the question mix to 1â€“100 questions.
              </p>
            )}
            {invalidDates && (
              <p className="q-alert">Check the availability dates.</p>
            )}
            <fieldset
              className="q-actions"
              disabled={Boolean(
                saving || unavailable || invalidCount || invalidDates,
              )}
            >
              <button
                className={"q-btn" + (quiz ? " primary" : "")}
                type="submit"
                value="save"
              >
                {saving ? "Savingâ€¦" : quiz ? "Save changes" : "Save draft"}
              </button>
              {!quiz && (
                <button className="q-btn primary" type="submit" value="publish">
                  Publish quiz
                </button>
              )}
            </fieldset>
            {quiz && (
              <p className="q-help">
                {quiz.is_published
                  ? "Changes will apply to the published quiz."
                  : "The quiz will remain a draft."}
              </p>
            )}
          </aside>
        </form>
      )}
    </>
  );
}
