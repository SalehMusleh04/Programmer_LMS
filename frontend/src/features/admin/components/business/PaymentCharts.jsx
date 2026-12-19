import { useReducedMotion } from "motion/react";
import { BookOpen } from "lucide-react";
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from "recharts";
import AdminDataState from "../ui/AdminDataState";
import { ReportCard } from "../AdminReportingLayout";
import AdminReportDonut from "../AdminReportDonut";
import { avatarSource } from "../../services/usersApi";
import { formatDate } from "../../utils/userManagement";
import { money } from "../../utils/reporting";

export function RevenueTrend({ state }) {
    const reduced = useReducedMotion();
    const stats = state.stats.data;
    return <ReportCard title="Revenue Trend">
        <p>Paid revenue by checkout date (UTC){stats ? ` · ${stats.currency}` : ""}</p>
        <AdminDataState {...state.stats} empty={!stats?.trend.length && !state.invalidDate}
            message="No paid revenue in this period" retry={state.retry} loadingLabel="Loading revenue trend" />
        {stats?.trend.length > 0 && <div className="athar-report-chart">
            <ResponsiveContainer width="100%" height="100%">
                <BarChart data={stats.trend.map((day) => ({ ...day, numericAmount: Number(day.amount) }))}>
                    <CartesianGrid stroke="var(--athar-chart-track)" vertical={false} />
                    <XAxis dataKey="date" minTickGap={28} tickFormatter={formatDate} axisLine={false} tickLine={false} />
                    <YAxis width={78} tickFormatter={(amount) => money(amount, stats.currency)} axisLine={false} tickLine={false} />
                    <Tooltip formatter={(_, __, item) => [money(item.payload.amount, stats.currency), "Paid revenue"]} labelFormatter={formatDate} />
                    <Bar dataKey="numericAmount" fill="var(--athar-report-success)" radius={[5, 5, 0, 0]} isAnimationActive={!reduced} />
                </BarChart>
            </ResponsiveContainer>
        </div>}
    </ReportCard>;
}

export function PaymentSidebar({ state }) {
    const stats = state.stats.data;
    const items = stats && [
        { key: "paid", label: "Paid", count: stats.paid, color: "var(--athar-report-success)" },
        { key: "pending", label: "Pending", count: stats.pending, color: "var(--athar-report-pending)" },
        { key: "failed", label: "Failed", count: stats.failed, color: "var(--athar-report-danger)" },
    ];
    const update = (key, value) => state.update(key, state.filters[key] === value ? "" : value);
    return <>
        <ReportCard title="Top Revenue Courses">
            <AdminDataState {...state.stats} retry={state.retry} empty={!stats?.courses.length} message="No paid courses in this period" loadingLabel="Loading top courses" />
            <div className="athar-report-progress-list athar-revenue-courses">
                {stats?.courses.map(({ course, revenue, paid_count }) => {
                    const thumbnail = avatarSource(course?.thumbnail);
                    return <button type="button" key={course.id} aria-pressed={String(state.filters.course_id) === String(course.id)}
                        onClick={() => update("course_id", String(course.id))}>
                        <span className="athar-report-course">{thumbnail ? <img src={thumbnail} alt="" /> :
                            <span className="athar-section-icon"><BookOpen size={16} aria-hidden="true" /></span>}
                            <span><strong>{course.title}</strong><small>{paid_count} paid</small></span></span>
                        <strong>{money(revenue, stats.currency)}</strong>
                        <progress max={100} value={Number(stats.revenue) ? Number(revenue) / Number(stats.revenue) * 100 : 0}
                            aria-label={`${course.title} share of paid revenue`} />
                    </button>;
                })}
            </div>
        </ReportCard>
        <ReportCard title="Payment Status">
            <AdminDataState {...state.stats} retry={state.retry} loadingLabel="Loading payment status" />
            {items && <div className="athar-report-donut-large"><AdminReportDonut items={items} total={stats.total} selected={state.filters.status}
                onSelect={(value) => state.update("status", value)} /></div>}
            {stats?.total === 0 && <p>No payments in this reporting scope.</p>}
        </ReportCard>
    </>;
}
