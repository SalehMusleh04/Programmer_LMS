import { useCallback, useState } from "react";
import { createPortal } from "react-dom";
import { useSearchParams } from "react-router-dom";
import { Tabs } from "radix-ui";
import { Activity, BarChart3, Download, TrendingUp, Users } from "lucide-react";
import { toast } from "sonner";
import { Area, AreaChart, Bar, BarChart, CartesianGrid, Legend, ResponsiveContainer, Tooltip, XAxis, YAxis } from "recharts";
import api from "../../../api/axios";
import { ReportCard, ReportSelect } from "../components/AdminReportingLayout";
import PaymentCourseSelect from '../components/business/PaymentCourseSelect';
import AdminReportDonut from "../components/AdminReportDonut";
import AdminDataState from "../components/ui/AdminDataState";
import AdminDataTable from "../components/ui/AdminDataTable";
import AdminDatePicker from "../components/ui/AdminDatePicker";
import AdminKpiCards from "../components/ui/AdminKpiCards";
import AdminPageHeader from "../components/ui/AdminPageHeader";
import AdminPagination from "../components/ui/AdminPagination";
import { Button } from "../components/ui/Button";
import useAdminRequest from "../hooks/useAdminRequest";
import { avatarSource, downloadAdminCsv } from "../services/usersApi";
import { money } from "../utils/reporting";
import { formatDate } from "../utils/userManagement";
import "../styles/admin-dashboard.css";

const tabs = ["Users", "Instructors", "Courses", "Financial", "Learning", "AI"];
const colors = ["var(--athar-report-success)", "var(--athar-report-pending)", "var(--athar-report-danger)", "var(--adm-lavender)"];
const percentage = (value) => value == null ? "N/A" : value + "%";
const decimal = (value) => value == null ? "N/A" : Number(value).toLocaleString(undefined, { maximumFractionDigits: 2 });
const blank = () => {};

const featureLabel = (value) => value.replaceAll("_", " ").replace(/^./, (letter) => letter.toUpperCase());
const reportOptions = (entity) => async (search, _value, signal) => (
    await api.get("/admin/reports/options/" + entity, { params: { search }, signal })
).data.data;
const categories = reportOptions("categories");
const instructors = reportOptions("instructors");
const courses = reportOptions("courses");
const definitions = {
    ai: {
        kpis: [["requests", "Total AI Requests"], ["http_success_rate", "HTTP Success Rate", percentage], ["failed", "Failed Requests"], ["active_features", "Active AI Features"]],
        table: "Aggregated AI Usage", columns: [["period", "Period (UTC)", formatDate], ["feature", "Feature", featureLabel], ["requests", "Requests"], ["successful", "Successful"], ["failed", "Failed"], ["http_success_rate", "HTTP Success Rate", percentage]],
    },
    users: {
        kpis: [["total", "New Users"], ["students", "New Students"], ["instructors", "New Instructors"], ["growth", "User Growth Rate", percentage]],
        table: "Registration Breakdown", columns: [["period", "Period (UTC)", formatDate], ["students", "Students"], ["instructors", "Instructors"], ["total", "Total"]],
    },
    instructors: {
        kpis: [["new_instructors", "New Instructors"], ["instructors", "Publishing Instructors"], ["rating", "Average Course Rating", decimal], ["average_enrollments", "Average Enrollments per Instructor", decimal]],
        table: "Instructor Performance", columns: [["name", "Instructor"], ["courses", "Courses"], ["enrollments", "Enrollments"], ["rating", "Rating", decimal], ["completion", "Completion", percentage]],
    },
    courses: {
        kpis: [["courses", "Published Courses"], ["enrollments", "Course Enrollments"], ["rating", "Average Course Rating", decimal], ["completion", "Completion Rate", percentage]],
        table: "Course Performance", columns: [["name", "Course"], ["instructor", "Instructor"], ["enrollments", "Enrollments"], ["rating", "Rating", decimal], ["completion", "Completion", percentage]],
    },
    financial: {
        kpis: [["revenue", "Total Revenue", "money"], ["sales", "Paid Transactions"], ["average_sale", "Average Transaction", "money"], ["growth", "Revenue Growth", percentage]],
        table: "Revenue Breakdown", columns: [["name", "Course"], ["sales", "Sales"], ["revenue", "Revenue", "money"], ["average_sale", "Average Sale", "money"], ["revenue_share", "Revenue Share", percentage]],
    },
    learning: {
        kpis: [["completed", "Completed Courses"], ["completion", "Completion Rate", percentage], ["average_score", "Average Quiz Score", percentage], ["pass_rate", "Quiz Pass Rate", percentage]],
        table: "Learning Outcomes", columns: [["name", "Course"], ["enrollments", "Enrollments"], ["completed", "Completed"], ["completion", "Completion", percentage], ["average_score", "Average Score", percentage], ["pass_rate", "Pass Rate", percentage]],
    },
};

function Distribution({ title, items, total, totalLabel }) {
    return <ReportCard title={title}>{total > 0 ?
        <AdminReportDonut items={items.map((item, index) => ({ ...item, color: colors[index % colors.length] }))} total={total} totalLabel={totalLabel} /> :
        <AdminDataState empty message="No data in this period" />}</ReportCard>;
}

function Ranked({ title, rows, field, format = decimal, valueLabel }) {
    const maximum = Math.max(1, ...rows.map((row) => Number(row[field] ?? 0)));
    return <ReportCard title={title}>{!rows.length ? <AdminDataState empty message="No matching records" /> :
        <ol className="athar-dashboard-ranking">{rows.map((row) => <li key={row.id}>
            <span className="athar-report-course">{row.image && <img src={avatarSource(row.image)} alt="" />}{row.name}</span>
            <strong>{format(row[field])}</strong>
            <progress value={row[field] ?? 0} max={maximum} aria-label={row.name + " " + valueLabel} />
        </li>)}</ol>}</ReportCard>;
}

function PeriodChart({ title, rows, fields, area = false, percent = false, format = decimal, previous = false, axis = "period" }) {
    const Chart = area ? AreaChart : BarChart;
    const Series = area ? Area : Bar;
    return <ReportCard title={title}>
        {!rows.length ? <AdminDataState empty message="No data in this period" /> :
            <div className="athar-report-chart"><ResponsiveContainer width="100%" height="100%">
                <Chart data={rows} accessibilityLayer>
                    <CartesianGrid vertical={false} stroke="var(--athar-chart-track)" />
                    <XAxis dataKey={axis} tickFormatter={axis === "period" ? formatDate : undefined} minTickGap={25} />
                    <YAxis width={65} domain={percent ? [0, 100] : undefined} tickFormatter={format} />
                    <Legend /><Tooltip labelFormatter={axis === "period" ? formatDate : undefined} formatter={(value, label, item) => previous && item.dataKey === "previous" ? [format(value), label + " · " + formatDate(item.payload.previousDate)] : [format(value), label]} />
                    {fields.map(([field, label], index) => <Series key={field} name={label} dataKey={field}
                        fill={colors[index]} stroke={area ? colors[index] : undefined} fillOpacity={area ? .25 : 1} isAnimationActive={false} />)}
                </Chart>
            </ResponsiveContainer></div>}
    </ReportCard>;
}

function ReportCharts({ report, data }) {
    if (report === "ai") {
        const items = (values) => Object.entries(values ?? {}).map(([key, count]) => ({ key, label: featureLabel(key), count }));
        const featureItems = items(data.features);
        const days = {};
        for (const row of data.trend) {
            days[row.period] ??= { period: row.period };
            days[row.period][row.feature] = row.requests;
        }
        const outcomes = items(Object.fromEntries(["successful", "failed", "unresolved", "unknown"].map((key) => [key, data.kpis[key]])));
        return <>
            <p>HTTP success excludes unresolved attempts and records without an HTTP outcome. Application validation and persistence are separate. Logs are local to this server and retained for up to 90 days. Coverage for new features begins when monitoring is enabled.</p>
            {data.incomplete && <p role="status">Some records are outside retention or could not be read.</p>}
            <PeriodChart title="AI Usage Trend" rows={Object.values(days).reverse()} fields={featureItems.map(({ key, label }) => [key, label])} />
            <div className="athar-dashboard-row">
                <Distribution title="Request Outcomes" items={outcomes} total={data.kpis.requests} totalLabel="Requests" />
                <Distribution title="AI Usage by Feature" items={featureItems} total={data.kpis.requests} totalLabel="Requests" />
            </div>
            <Ranked title="Failure Breakdown" rows={items(data.errors).map(({ key, label, count }) => ({ id: key, name: label, count }))} field="count" valueLabel="failed requests" />
        </>;
    }
    const categories = (data.categories ?? []).map(({ id, name, total }) => ({ key: id ?? "none", label: name ?? "Uncategorized", count: Number(total) }));
    const categoryTotal = categories.reduce((total, item) => total + item.count, 0);
    if (report === "users") {
        const items = ["students", "instructors"].map((key) => ({ key, label: key === "students" ? "Students" : "Instructors", count: data.kpis[key] }));
        return <div className="athar-dashboard-row athar-dashboard-row-wide">
            <PeriodChart title="Registrations Trend" rows={data.trend} fields={[["students", "Students"], ["instructors", "Instructors"]]} />
            <div className="athar-dashboard-content">
                <Distribution title="User Composition" items={items} total={data.kpis.total} totalLabel="Registrations" />
                <ReportCard title="Current Account Status">
                    <ul className="athar-dashboard-list">{Object.entries(data.statuses ?? {}).map(([status, count]) => <li key={status}>
                        <span>{status}</span><progress value={count} max={data.kpis.total} aria-label={status} /><strong>{count}</strong>
                    </li>)}</ul>
                </ReportCard>
            </div>
        </div>;
    }
    if (report === "financial") {
        const previous = data.previous_trend.map(({ period, revenue }) => ({ previousDate: period, previous: Number(revenue) }));
        const current = data.trend.map(({ period, revenue }, index) => ({ period, revenue: Number(revenue), ...previous[index] }));
        const displayMoney = (value) => money(value, data.currency);
        return <>
            <PeriodChart title="Revenue Trend" rows={current} fields={[["revenue", "Current Period"], ["previous", "Previous Period"]]} area previous format={displayMoney} />
            <div className="athar-dashboard-row">
                <Ranked title="Top Revenue Courses" rows={data.top} field="revenue" valueLabel="revenue" format={displayMoney} />
                <Distribution title="Revenue by Category" items={categories} total={categoryTotal} totalLabel={data.currency} />
            </div>
        </>;
    }
    if (report === "learning") {
        const items = [
            { key: "completed", label: "Completed", count: data.kpis.completed },
            { key: "in_progress", label: "In Progress", count: data.kpis.enrollments - data.kpis.completed - data.kpis.not_started },
            { key: "not_started", label: "Not Started", count: data.kpis.not_started },
        ];
        return <>
            <PeriodChart title="Learning Performance" rows={data.trend ?? []} fields={[["average_score", "Average quiz score"], ["pass_rate", "Quiz pass rate"]]} percent format={percentage} />
            <div className="athar-dashboard-row">
                <Distribution title="Enrollment Progress" items={items} total={data.kpis.enrollments} totalLabel="Enrollments" />
                <Ranked title="Course Completion Comparison" rows={data.top} field="completion" valueLabel="completion" format={percentage} />
            </div>
        </>;
    }
    return <div className="athar-dashboard-row">
        <Ranked title={report === "instructors" ? "Top Instructors by Enrollments" : "Top Courses by Enrollments"}
            rows={data.top} field="enrollments" valueLabel="enrollments" />
        {report === "instructors" ? <PeriodChart title="Instructor Productivity" rows={data.productivity ?? []} fields={[["courses", "Published courses"]]} axis="name" /> :
            <Distribution title="Courses by Category" items={categories} total={categoryTotal} totalLabel="Published courses" />}
    </div>;
}

function ActiveReport({ report, exportSlot }) {
    const definition = definitions[report];
    const [filters, setFilters] = useState({ page: 1, per_page: 15 });
    const [draft, setDraft] = useState({ from: "", to: "", search: "", category_id: "", instructor_id: "", course_id: "" });
    const [revision, setRevision] = useState(0);
    const [exporting, setExporting] = useState(false);
    const load = useCallback(async (signal) => {
        const { data } = await api.get("/admin/reports/" + report, { params: filters, signal });
        return { ...data.data, revision };
    }, [report, filters, revision]);
    const request = useAdminRequest(load);
    const data = request.data;
    const retry = () => setRevision((value) => value + 1);
    const update = (key, value) => setFilters((current) => ({ ...current, [key]: value, page: key === "page" ? value : 1 }));
    const setField = (key, value) => setDraft((current) => ({ ...current, [key]: value }));
    const invalidDates = Boolean(draft.from || draft.to) && (!draft.from || !draft.to || draft.from > draft.to);
    const formatFor = (format) => format === "money" ? (value) => value == null ? "N/A" : money(value, data.currency) : format ?? decimal;
    const cards = definition.kpis.map(([key, label, format], i) => ({
        key, label, format: formatFor(format), icon: [Users, BarChart3, Activity, TrendingUp][i],
        caption: key === "completed" ? "Completed enrollments in this cohort" : "Selected period", visualization: "none",
    }));
    const columns = definition.columns.map(([key, label, format]) => ({
        accessorKey: key, header: label, cell: ({ row }) => key === "name" && row.original.image ?
            <span className="athar-report-course"><img src={avatarSource(row.original.image)} alt="" />{row.original[key]}</span> :
            format ? formatFor(format)(row.original[key]) : row.original[key],
    }));

    async function download() {
        setExporting(true);
        try { await downloadAdminCsv("reports/" + report, filters); }
        catch { toast.error("Unable to export this report."); }
        finally { setExporting(false); }
    }

    return <div className="athar-dashboard-content">
        {exportSlot && createPortal(<Button type="button" variant="outline" disabled={exporting || !data?.meta.total} onClick={download}>
            <Download size={16} /> {exporting ? "Exporting…" : "Export CSV"}</Button>, exportSlot)}
        <form className="athar-dashboard-scope" onSubmit={(event) => { event.preventDefault(); if (!invalidDates) setFilters({ ...filters, ...draft, page: 1 }); }}>
            <span className="athar-dashboard-date"><span>From</span><AdminDatePicker label="From" value={draft.from} onChange={(value) => setField("from", value)} /></span>
            <span className="athar-dashboard-date"><span>To</span><AdminDatePicker label="To" value={draft.to} onChange={(value) => setField("to", value)} invalid={Boolean(draft.from && draft.to && draft.from > draft.to)} /></span>
            {!["users", "ai"].includes(report) && <>
                <label>Search <input className="athar-input" value={draft.search} maxLength={120} onChange={(event) => setField("search", event.target.value)} /></label>
                <PaymentCourseSelect label="Category" allLabel="All categories" emptyLabel="No categories" loadOptions={categories} value={draft.category_id} onChange={(value) => setField("category_id", value)} />
                {report !== "instructors" && <PaymentCourseSelect label="Instructor" allLabel="All instructors" emptyLabel="No instructors" loadOptions={instructors} value={draft.instructor_id} onChange={(value) => setField("instructor_id", value)} />}
                {report === "learning" && <PaymentCourseSelect emptyLabel="No courses" loadOptions={courses} value={draft.course_id} onChange={(value) => setField("course_id", value)} />}
                <ReportSelect label="Sort" options={report === "financial" ? [["revenue", "Revenue"], ["sales", "Sales"], ["name", "Course name"]] :
                    [["enrollments", "Enrollments"], ["name", "Name"], ["rating", "Rating"], ["completion", "Completion"]]}
                    value={filters.sort ?? (report === "financial" ? "revenue" : "enrollments")} onChange={(value) => update("sort", value)} />
            </>}
            {report === "users" && <ReportSelect label="Role" options={[["", "All roles"], ["student", "Students"], ["instructor", "Instructors"]]}
                value={filters.role ?? ""} onChange={(value) => update("role", value)} />}
            {report === "ai" && <>
                <ReportSelect label="Feature" options={[["", "All features"], ...["review_moderation", "gemini_connection", "instructor_quiz_blueprint", "student_quiz_generation", "dashboard_insights"].map((id) => [id, featureLabel(id)])]}
                    value={filters.feature ?? ""} onChange={(value) => update("feature", value)} />
                <ReportSelect label="Operation" options={[["", "All operations"], ...["generate", "refresh", "moderation", "test_prompt", "test_connection", "model_discovery"].map((id) => [id, featureLabel(id)])]}
                    value={filters.operation ?? ""} onChange={(value) => update("operation", value)} />
            </>}
            {["users", "financial", "ai"].includes(report) && <ReportSelect label="Group by" options={[["day", "Day"], ["week", "Week"], ["month", "Month"]]}
                value={filters.group_by ?? "day"} onChange={(value) => update("group_by", value)} />}
            {report === "financial" && data && <ReportSelect label="Currency" options={data.currencies.map((code) => [code, code.toUpperCase()])}
                value={data.currency.toLowerCase()} onChange={(value) => update("currency", value)} />}
            <Button type="submit" variant="outline" disabled={invalidDates}>Apply filters</Button>

        </form>
        {data && <p>{formatDate(data.period.from)} – {formatDate(data.period.to)} · UTC</p>}
        <AdminKpiCards request={{ ...request, data: data?.kpis }} cards={cards} retry={retry} sectionLabel="Report metrics" />
        {data && <ReportCharts report={report} data={data} />}
        {data && <ReportCard title={definition.table}>
            {!data.rows.length ? <AdminDataState empty message="No matching rows" /> :
                <AdminDataTable data={data.rows.map((row) => ({ id: row.period, ...row }))} columns={columns} onOpen={blank} caption={definition.table} />}
            <AdminPagination meta={data.meta} onPage={(page) => update("page", page)} onPageSize={(size) => update("per_page", size)} label="Rows" />
        </ReportCard>}
    </div>;
}

export default function AdminReports() {
    const [params, setParams] = useSearchParams();
    const [exportSlot, setExportSlot] = useState(null);
    const selected = params.get("tab");
    const report = tabs.some((tab) => tab.toLowerCase() === selected) ? selected : "users";
    return <div className="athar-users-page athar-dashboard">
        <AdminPageHeader title="Reports" headingId="athar-reports-heading" description="Analyze platform performance by reporting period."><div ref={setExportSlot} /></AdminPageHeader>
        <Tabs.Root value={report} onValueChange={(value) => setParams({ tab: value })}>
            <Tabs.List className="athar-role-tabs athar-report-tabs" aria-label="Report type">
                {tabs.map((tab) => <Tabs.Trigger key={tab} value={tab.toLowerCase()}>{tab}</Tabs.Trigger>)}
            </Tabs.List>
            <Tabs.Content key={report} value={report}><ActiveReport report={report} exportSlot={exportSlot} /></Tabs.Content>
        </Tabs.Root>
    </div>;
}
