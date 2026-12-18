import { Dialog } from "radix-ui";
import { BookOpen, ClipboardList, X } from "lucide-react";
import useAdminPortal from "../../hooks/useAdminPortal";
import AdminDataState from "../ui/AdminDataState";
import { Button } from "../ui/Button";
import { UserBadge } from "../users/UserIdentity";
import { formatDate, titleCase } from "../../utils/userManagement";

function Section({ title, children, Icon = ClipboardList }) {
    return <section className="athar-sheet-section">
        <h3><span className="athar-section-icon"><Icon size={20} /></span>{title}</h3>
        {children}
    </section>;
}

function Quizzes({ quizzes }) {
    return quizzes.length > 0 && <ul className="adm:space-y-2">
        {quizzes.map((quiz) => <li key={quiz.id}>
            <details>
                <summary>{quiz.title} · {quiz.is_published ? "Published" : "Unpublished"}</summary>
                <p>{quiz.is_ai_generated ? "AI quiz" : "Quiz"} · Pass score {quiz.pass_score}%</p>
                {quiz.questions.length > 0 && <ol className="adm:list-decimal adm:pl-5">
                    {quiz.questions.map((question) => <li key={question.id}>{question.question_text}</li>)}
                </ol>}
            </details>
        </li>)}
    </ul>;
}

function CourseDetails({ course }) {
    return <>
        <Section title="Course information">
            <div className="athar-about">
                <p>Instructor · {course.instructor?.name || "Unavailable"}</p>
                <p>Category · {course.category?.name || "Uncategorized"}</p>
                <p>Level · {titleCase(course.level)}</p>
                <p>Price · {course.price == null ? "—" : `USD ${course.price}`}</p>
                <p>Created · {formatDate(course.created_at)}</p>
                {course.description && <p>{course.description}</p>}
            </div>
        </Section>
        <Section title="Enrollments and ratings">
            <div className="athar-about">
                <p>{course.enrollments_count} enrollments</p>
                <p>{course.reviews_avg_rating == null ? "No ratings" : `${Number(course.reviews_avg_rating).toFixed(2)}/5 across ${course.reviews_count} ratings`}</p>
            </div>
        </Section>
        <Section title="Paid sales">
            <div className="athar-about">
                {course.sales.length ? course.sales.map((sale) => <p key={sale.currency}>
                    {sale.currency} {sale.amount} · {sale.count} paid transactions
                </p>) : <p>No paid sales.</p>}
            </div>
        </Section>
        <Section title="Course preview" Icon={BookOpen}>
            {course.quizzes.length > 0 && <div className="athar-about"><strong>Course quizzes</strong><Quizzes quizzes={course.quizzes} /></div>}
            {course.sections.map((section) => <details className="athar-about adm:wrap-anywhere" key={section.id}>
                <summary>{section.title}</summary>
                {section.lessons.map((lesson) => <details className="athar-about" key={lesson.id}>
                    <summary>{lesson.title} · {titleCase(lesson.type)}</summary>
                    {lesson.content && <p>{lesson.content}</p>}
                    {/^(https?):\/\//i.test(lesson.video_url ?? "") && <p>
                        <a className="adm:underline" href={lesson.video_url} target="_blank" rel="noopener noreferrer">Open lesson video</a>
                    </p>}
                    <Quizzes quizzes={lesson.quizzes} />
                </details>)}
                <Quizzes quizzes={section.quizzes} />
            </details>)}
            {!course.sections.length && !course.quizzes.length && <p>No course content yet.</p>}
        </Section>
    </>;
}

export default function CatalogDetailsSheet({ scope, id, details, onClose, retry, busy, onAction, children }) {
    const container = useAdminPortal();
    const category = scope === "categories";
    const item = details.data;
    if (!container) return null;

    return <Dialog.Root open={!!id} onOpenChange={(open) => { if (!open && !busy) onClose(); }}>
        <Dialog.Portal container={container}>
            <Dialog.Overlay className="athar-overlay" />
            <Dialog.Content className="athar-sheet"
                onEscapeKeyDown={(event) => { if (busy) event.preventDefault(); }}
                onPointerDownOutside={(event) => { if (busy) event.preventDefault(); }}
                onCloseAutoFocus={(event) => { event.preventDefault(); document.querySelector("#athar-users-heading")?.focus(); }}>
                <header className="athar-sheet-header">
                    <Dialog.Title>{category ? "Category Details" : "Course Details"}</Dialog.Title>
                    <Dialog.Description className="admin-visually-hidden">Review catalog information and available actions.</Dialog.Description>
                    <Dialog.Close asChild><button type="button" className="athar-icon-button" aria-label="Close details" disabled={busy}><X size={22} /></button></Dialog.Close>
                </header>
                <div className="athar-sheet-body">
                    <AdminDataState loading={details.loading} error={details.error} retry={retry} loadingLabel="Loading details"
                        empty={!!id && !/^\d+$/.test(id)} message="Invalid record ID" />
                    {item && <>
                        <div className="athar-user-profile"><div>
                            <h3>{category ? item.name : item.title || "Untitled course"}</h3>
                            <UserBadge value={category ? (item.courses_count ? "used" : "unused") : item.status} />
                        </div></div>
                        {category ? <Section title="Category information">
                            <div className="athar-about">
                                <p>Slug · {item.slug}</p>
                                <p>{item.courses_count} courses</p>
                                <p>Created · {formatDate(item.created_at)}</p>
                            </div>
                        </Section> : <CourseDetails course={item} />}
                    </>}
                </div>
                {item && (category || item.status === "published") && <footer className="athar-sheet-footer adm:flex-wrap">
                    {category ? <>
                        <Button className="athar-sheet-action" disabled={busy} onClick={() => onAction("rename", item)}>Rename Category</Button>
                        {item.courses_count === 0 && <Button variant="destructive" disabled={busy} onClick={() => onAction("delete", item)}>Delete Category</Button>}
                    </> : item.unpublish_blocked ? <span>Unpublishing is unavailable while the course has enrollments or active payments.</span>
                        : <Button className="athar-sheet-action" variant="destructive" disabled={busy} onClick={() => onAction("unpublish", item)}>Unpublish Course</Button>}
                </footer>}
                {children}
            </Dialog.Content>
        </Dialog.Portal>
    </Dialog.Root>;
}
