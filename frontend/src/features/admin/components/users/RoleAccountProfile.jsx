import { ClipboardList } from "lucide-react";
import AdminPagination from "../ui/AdminPagination";
import { formatDate, titleCase } from "../../utils/userManagement";

const courseDetails = (row) => [row.title || "Untitled course", row.level && titleCase(row.level)];

const sections = {
    published_courses: ["Published courses", courseDetails],
    draft_courses: ["Draft courses", courseDetails],
    enrollments: ["Enrollments", (row) => [row.course?.title || "Untitled course", row.user?.name,
        `Enrolled ${formatDate(row.enrolled_at)}`,
        row.progress_percent == null ? null : `Progress ${row.progress_percent}%`,
        row.completed_at && `Completed ${formatDate(row.completed_at)}`]],
    applications: ["Application history", (row) => [row.specialization, titleCase(row.status), `Submitted ${formatDate(row.created_at)}`,
        row.reviewed_at && `Reviewed ${formatDate(row.reviewed_at)}`, row.admin_note]],
    quiz_results: ["Quiz results", (row) => [row.quiz?.title || "Quiz", `Attempt ${row.attempt_number}`, titleCase(row.status.replaceAll("_", " ")),
        row.status === "completed" && `${row.score}% · ${row.passed ? "Passed" : "Failed"}`, formatDate(row.submitted_at)]],
    payments: ["Payments", (row) => [`${row.amount} ${row.currency.toUpperCase()}`, row.course?.title, titleCase(row.status), formatDate(row.created_at)]],
    reviews: ["Reviews", (row) => [row.subject || "Review", `${row.rating}/5`, row.comment, formatDate(row.created_at)]],
    certificates: ["Certificates", (row) => [row.course?.title || "Untitled course", row.certificate_code,
        `Final score ${row.final_score}%`, formatDate(row.issued_at)]],
};

function ProfileSection({ title, children }) {
    return <section className="athar-sheet-section">
        <h3><span className="athar-section-icon"><ClipboardList size={20} /></span>{title}</h3>
        {children}
    </section>;
}

function ProfileRow({ title, values }) {
    return <div className="athar-about adm:wrap-anywhere">
        <strong>{title}</strong>
        {values.filter(Boolean).map((value, index) => <p key={index}>{value}</p>)}
    </div>;
}

export default function RoleAccountProfile({ user, onPage }) {
    const profile = user.profile;
    const professional = profile.professional;

    return <>
        {user.role === "instructor" && <>
            <ProfileSection title="Professional information">
                <ProfileRow title={professional?.specialization || "Specialization unavailable"} values={[
                    professional?.experience_years == null ? null : `${professional.experience_years} years of experience`,
                    professional?.portfolio_url && `Portfolio · ${professional.portfolio_url}`,
                    professional?.github_url && `GitHub · ${professional.github_url}`,
                    `Average instructor rating · ${profile.average_rating == null ? "No ratings" : `${profile.average_rating}/5`}`,
                ]} />
            </ProfileSection>
            <ProfileSection title="Paid sales">
                {profile.sales.length ? profile.sales.map(({ currency, amount, count }) =>
                    <ProfileRow key={currency} title={`${amount} ${currency}`} values={[`${count} paid transactions`]} />)
                    : <p>No paid sales.</p>}
            </ProfileSection>
        </>}
        {Object.entries(sections).map(([key, [title, describe]]) => {
            const section = profile[key];
            if (!section) return null;
            return <ProfileSection key={key} title={user.role === "student" && key === "enrollments" ? "Enrollments and learning progress" : title}>
                {section.data.length ? section.data.map((row) => {
                    const [heading, ...values] = describe(row);
                    return <ProfileRow key={row.id} title={heading} values={values} />;
                }) : <p>{section.meta.total ? "No records on this page." : "No records."}</p>}
                {section.meta.last_page > 1 && <AdminPagination label={title} meta={section.meta} onPage={(page) => onPage(key, page)} />}
            </ProfileSection>;
        })}
    </>;
}
