import useAdminTheme from "../hooks/useAdminTheme";
import { useCallback, useState } from "react";
import { Link } from "react-router-dom";
import { Activity, BookOpen, CheckCircle, ClipboardList, EyeOff, GraduationCap, TriangleAlert, Users, Wallet } from "lucide-react";

import { Area, AreaChart, Bar, BarChart, CartesianGrid, Legend, Line, LineChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from "recharts";
import api from "../../../api/axios";
import { ReportCard, ReportSelect } from "../components/AdminReportingLayout";
import DashboardInsightsCard from '../components/ai/DashboardInsightsCard';
import AdminReportDonut from "../components/AdminReportDonut";
import AdminDataState from "../components/ui/AdminDataState";
import AdminDatePicker from "../components/ui/AdminDatePicker";
import AdminKpiCards from "../components/ui/AdminKpiCards";
import AdminPageHeader from "../components/ui/AdminPageHeader";
import { Button } from "../components/ui/Button";
import useAdminRequest from "../hooks/useAdminRequest";
import { avatarSource } from "../services/usersApi";
import { money } from "../utils/reporting";
import { formatDate } from "../utils/userManagement";
import "../styles/admin-dashboard.css";

const ink = "var(--athar-report-pending)";
const lime = "var(--athar-report-success)";
const track = "var(--athar-chart-track)";
const palette = [lime, ink, "var(--athar-report-danger)", "var(--adm-lavender)", "var(--adm-sage)"];

const activityLabels = {
    student_registered: "Student registered",
    instructor_registered: "Instructor registered",
    application_submitted: "Instructor application submitted",
    application_approved: "Instructor application approved",
    application_rejected: "Instructor application rejected",
    payment_received: "Payment received",
    course_enrollment: "Course enrollment",
    course_completed: "Course completed",
    review_hidden: "Review hidden by AI",
};

const tasks = [
    ["pending_applications", "Pending instructor applications", ClipboardList, "/admin/instructor-applications?status=pending"],
    ["hidden_needing_review", "AI-hidden reviews needing human review", EyeOff, "/admin/reviews?queue=hidden_human"],
    ["failed_moderation", "Failed AI moderation", TriangleAlert, "/admin/reviews?status=failed"],
];

function relativeTime(value) {
    const seconds = Math.round((new Date(value).getTime() - Date.now()) / 1000);
    const formatter = new Intl.RelativeTimeFormat("en", { numeric: "auto" });
    if (Math.abs(seconds) < 60) return formatter.format(seconds, "second");
    if (Math.abs(seconds) < 3600) return formatter.format(Math.round(seconds / 60), "minute");
    if (Math.abs(seconds) < 86400) return formatter.format(Math.round(seconds / 3600), "hour");
    return formatter.format(Math.round(seconds / 86400), "day");
}
function kpiCards(currency) {
    return [
        ["students", "Total Students", Users],
        ["instructors", "Total Instructors", GraduationCap],
        ["revenue", "Total Revenue", Wallet, (value) => money(value, currency)],
        ["published_courses", "Published Courses", BookOpen],
        ["enrollments", "Total Enrollments", ClipboardList],
        ["completion_rate", "Completion Rate", CheckCircle, (value) => value == null ? "N/A" : value + "%"],
        ["pending_applications", "Pending Instructor Applications", ClipboardList],
        ["ai_hidden_reviews", "AI Hidden Reviews", EyeOff],
    ].map(([key, label, icon, format]) => ({
        key, label, icon, format, visualization: "none", caption: key === "revenue" ? "Selected period" : "Current snapshot",
    }));
}

function DashboardTooltip({ active, payload, label, format = (value) => value }) {
    if (!active || !payload?.length) return null;

    return <div className="athar-dashboard-tooltip">
        <strong>{formatDate(label)}</strong>
        <dl>{payload.map((item) => <div key={item.dataKey}>
            <dt><span style={{ backgroundColor: item.color }} aria-hidden="true" />{item.name}</dt>
            <dd>{format(item.value)}</dd>
        </div>)}</dl>
    </div>;
}
function Chart({ title, rows, columns, children }) {
    return <ReportCard title={title}>
        {rows.length === 0 ? <AdminDataState empty message="No data in this period" /> : <>
            <div className="athar-report-chart"><ResponsiveContainer width="100%" height="100%">{children}</ResponsiveContainer></div>
            <details className="athar-dashboard-chart-values">
                <summary>View chart values</summary>
                <div className="athar-table-scroll"><table>
                    <caption className="admin-visually-hidden">{title}</caption>
                    <thead><tr><th scope="col">Date (UTC)</th>{columns.map(([key, label]) => <th key={key} scope="col">{label}</th>)}</tr></thead>
                    <tbody>{rows.map((row) => <tr key={row.date}><th scope="row">{formatDate(row.date)}</th>
                        {columns.map(([key, , format]) => <td key={key}>{format ? format(row[key]) : row[key]}</td>)}
                    </tr>)}</tbody>
                </table></div>
            </details>
        </>}
    </ReportCard>;
}

function DashboardSections({ data }) {
    const { reducedMotion: reduced } = useAdminTheme();
    const categoryItems = data.enrollments_by_category.map(({ id, name, total }, index) => ({
        key: id ?? "uncategorized", label: name ?? "Uncategorized", count: Number(total), color: palette[index % palette.length],
    }));
    const revenue = data.revenue_trend.map((row) => ({ ...row, amount: Number(row.amount) }));
    const formatMoney = (value) => money(value, data.currency);

    return <div className="athar-dashboard-content">
        <div className="athar-dashboard-row athar-dashboard-row-wide">
            <Chart title="User Growth" rows={data.user_growth} columns={[["students", "Students"], ["instructors", "Instructors"]]}>
                <LineChart data={data.user_growth} accessibilityLayer>
                    <CartesianGrid stroke={track} vertical={false} />
                    <XAxis dataKey="date" tickFormatter={formatDate} minTickGap={25} />
                    <YAxis allowDecimals={false} width={44} />
                    <Tooltip content={<DashboardTooltip />} /><Legend />
                    <Line dataKey="students" name="Students" stroke={lime} strokeWidth={3} dot={false} isAnimationActive={!reduced} />
                    <Line dataKey="instructors" name="Instructors" stroke={ink} strokeWidth={3} strokeDasharray="5 3" dot={false} isAnimationActive={!reduced} />
                </LineChart>
            </Chart>
            <ReportCard title="Action Center" className="athar-dashboard-action">
                {tasks.every(([key]) => !data.action_center[key]) ? <AdminDataState empty message="You're all caught up!" /> :
                    <ul className="athar-dashboard-list">{tasks.map(([key, label, Icon, path]) => <li key={key}>
                        <Link to={path}><Icon size={18} aria-hidden="true" /><span>{label}</span><strong className="athar-dashboard-task-count" data-priority={key === "pending_applications" ? "pending" : "attention"}>{data.action_center[key]}</strong></Link>
                    </li>)}</ul>}
            </ReportCard>
        </div>
        <div className="athar-dashboard-row">
            <ReportCard title="Top Courses by Enrollments">
                {data.top_courses.length === 0 ? <AdminDataState empty message="No course enrollments in this period" /> :
                    <ol className="athar-report-progress-list athar-dashboard-ranking">
                        {data.top_courses.map(({ course_id, total, course }) => <li key={course_id}>
                            <Link className="athar-report-course" to={"/admin/courses/" + course_id}>
                                {course.thumbnail ? <img src={avatarSource(course.thumbnail)} alt="" /> :
                                    <span className="athar-section-icon"><BookOpen size={16} aria-hidden="true" /></span>}
                                <strong>{course.title}</strong>
                            </Link>
                            <strong>{total.toLocaleString()}</strong>
                            <progress value={total} max={data.top_courses[0].total} aria-label={course.title + " enrollments"} />
                        </li>)}
                    </ol>}
            </ReportCard>
            <ReportCard title="Enrollments by Category">
                {categoryItems.length > 0 ? <AdminReportDonut rounded items={categoryItems} total={categoryItems.reduce((sum, item) => sum + item.count, 0)} totalLabel="Enrollments" /> :
                    <AdminDataState empty message="No category enrollments in this period" />}
            </ReportCard>
        </div>
        <div className="athar-dashboard-row athar-dashboard-row-wide">
            <Chart title="Learning Performance" rows={data.learning_performance}
                columns={[["average_score", "Average quiz score", (value) => value + "%"], ["pass_rate", "Quiz pass rate", (value) => value + "%"]]}>
                <BarChart data={data.learning_performance} accessibilityLayer>
                    <CartesianGrid stroke={track} vertical={false} />
                    <XAxis dataKey="date" tickFormatter={formatDate} minTickGap={25} />
                    <YAxis domain={[0, 100]} tickFormatter={(value) => value + "%"} width={52} />
                    <Tooltip content={<DashboardTooltip format={(value) => value + "%"} />} /><Legend />
                    <Bar dataKey="average_score" name="Average quiz score" fill={lime} radius={[5, 5, 0, 0]} isAnimationActive={!reduced} />
                    <Bar dataKey="pass_rate" name="Quiz pass rate" fill={ink} radius={[5, 5, 0, 0]} isAnimationActive={!reduced} />
                </BarChart>
            </Chart>
            <ReportCard title="Recent Activity">
                {data.recent_activity.length === 0 ? <AdminDataState empty message="No recent activity" /> :
                    <ol className="athar-dashboard-list">{data.recent_activity.map(({ type, id, at, path }) => <li key={type + id + at}>
                        <Activity size={16} aria-hidden="true" />
                        <span>{path ? <Link to={path}>{activityLabels[type]}</Link> : activityLabels[type]}
                            <time dateTime={at} title={new Date(at).toLocaleString()}>{relativeTime(at)}</time>
                        </span>
                    </li>)}</ol>}
            </ReportCard>
        </div>
        <div className="athar-dashboard-row athar-dashboard-row-revenue">
            <Chart title={"Revenue Trend · " + data.currency} rows={revenue} columns={[["amount", "Paid revenue", formatMoney]]}>
                <AreaChart data={revenue} accessibilityLayer>
                    <defs><linearGradient id="athar-dashboard-revenue" x1="0" x2="0" y1="0" y2="1">
                        <stop offset="0%" stopColor={lime} stopOpacity={0.42} /><stop offset="100%" stopColor={lime} stopOpacity={0.04} />
                    </linearGradient></defs>
                    <CartesianGrid stroke={track} vertical={false} />
                    <XAxis dataKey="date" tickFormatter={formatDate} minTickGap={25} />
                    <YAxis tickFormatter={formatMoney} width={85} />
                    <Tooltip content={<DashboardTooltip format={formatMoney} />} />
                    <Area dataKey="amount" name="Paid revenue" stroke={lime} strokeWidth={3} fill="url(#athar-dashboard-revenue)" isAnimationActive={!reduced} />
                </AreaChart>
            </Chart>
            <DashboardInsightsCard growth={data.user_growth} key={JSON.stringify([data.period, data.currency])} scope={{ ...data.period, currency: data.currency.toLowerCase() }} />
        </div>
    </div>;
}

export default function AdminDashboard() {
    const [range, setRange] = useState({ from: "", to: "" });
    const [scope, setScope] = useState({});
    const [revision, setRevision] = useState(0);
    const load = useCallback(async (signal) => {
        const { data } = await api.get("/admin/dashboard", { params: scope, signal });
        return { ...data.data, revision };
    }, [scope, revision]);
    const request = useAdminRequest(load);
    const data = request.data;
    const retry = () => setRevision((value) => value + 1);
    const shownRange = { from: range.from || data?.period.from || "", to: range.to || data?.period.to || "" };
    const invalid = !shownRange.from || !shownRange.to || shownRange.from > shownRange.to;

    return <div className="athar-users-page athar-dashboard">
        <AdminPageHeader title="Overview" description="Platform growth, learning and priorities." headingId="athar-dashboard-heading"
            summary={data && <span className="athar-dashboard-total"><strong>{data.total_users.toLocaleString()}</strong> total users</span>}>
            <form className="athar-dashboard-scope" onSubmit={(event) => { event.preventDefault(); if (!invalid) setScope({ ...scope, ...shownRange }); }}>
                <span className="athar-dashboard-date"><span>From</span><AdminDatePicker label="From" value={shownRange.from} onChange={(from) => setRange({ ...shownRange, from })} /></span>
                <span className="athar-dashboard-date"><span>To</span><AdminDatePicker label="To" value={shownRange.to} onChange={(to) => setRange({ ...shownRange, to })} invalid={Boolean(shownRange.from && shownRange.to && invalid)} /></span>
                <Button type="submit" variant="outline" disabled={invalid}>Apply dates</Button>
            </form>
        </AdminPageHeader>
        {data && <div className="athar-dashboard-scope">
            <p>{formatDate(data.period.from)} – {formatDate(data.period.to)} · UTC</p>
            <ReportSelect label="Revenue currency" value={data.currency.toLowerCase()}
                options={data.currencies.map((code) => [code, code.toUpperCase()])}
                onChange={(currency) => setScope({ ...scope, currency })} />
        </div>}
        <AdminKpiCards request={{ ...request, data: data?.kpis }} cards={kpiCards(data?.currency)} retry={retry} sectionLabel="Dashboard metrics" />
        {data && <DashboardSections data={data} />}
    </div>;
}
