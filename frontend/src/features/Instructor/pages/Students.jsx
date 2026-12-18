import { BookOpen, CircleCheck, TrendingUp, Users } from "lucide-react";
import { fetchInstructorStudents } from "../api/studentsApi";
import { dateLabel, useInstructorList } from "../useInstructorList";
import { Filters, ListResults, Person } from "../components/InstructorList";
import "../styles/students.css";

const sorts = {
  "": "Newest enrollment", oldest: "Oldest enrollment", name: "Name A–Z",
  progress_high: "Highest avg. progress", progress_low: "Lowest avg. progress",
};

function Progress({ course }) {
  const percent = Number(course.pivot.progress_percent);
  const status = percent === 100 ? "Completed" : percent > 0 ? "In progress" : "Not started";
  return <div className="course-row">
    <div className="course-title">
      <strong dir="auto">{course.title}</strong>
      <small>Enrolled {dateLabel(course.pivot.enrolled_at)}</small>
    </div>
    <div className="il-progress">
      <span>{status}</span>
      <strong>{percent}%</strong>
      <progress aria-label={course.title + " progress"} value={percent} max="100" />
    </div>
  </div>;
}

export default function Students() {
  const list = useInstructorList(fetchInstructorStudents);
  const { data, filters, update } = list;
  const summary = data?.summary;
  return <section className="instructor-page students-page il-page">
    <header className="page-header">
      <h1>Students</h1>
      <p>Track enrollment and progress across your courses.</p>
    </header>
    <dl className="il-summary" aria-label="Matching enrollments">
      <div><dt><Users size={18} />Students</dt><dd>{data?.total ?? "—"}</dd></div>
      <div><dt><BookOpen size={18} />Enrollments</dt><dd>{summary?.enrollments ?? "—"}</dd></div>
      <div><dt><TrendingUp size={18} />Avg. progress</dt><dd>{summary ? summary.average_progress + "%" : "—"}</dd></div>
      <div><dt><CircleCheck size={18} />Completions</dt><dd>{summary?.completed ?? "—"}</dd></div>
    </dl>
    <Filters list={list} placeholder="Name or email" sorts={sorts}>
      <label>Progress
        <select value={filters.progress || ""} onChange={e => update({ progress: e.target.value })}>
          <option value="">All progress</option>
          <option value="not_started">Not started</option>
          <option value="in_progress">In progress</option>
          <option value="completed">Completed</option>
        </select>
      </label>
    </Filters>
    <ListResults list={list} meta={data} noun="students">
      <div className="students-table-wrap">
        <table className="students-table" aria-label="Student enrollments">
          <thead><tr><th scope="col">Student</th><th scope="col">Courses &amp; progress</th></tr></thead>
          <tbody>
            {data?.data.map(student => <tr key={student.id}>
              <td><Person person={student}>{student.email}</Person></td>
              <td>{student.enrolled_courses.map(course => <Progress key={course.id} course={course} />)}</td>
            </tr>)}
          </tbody>
        </table>
      </div>
    </ListResults>
  </section>;
}
