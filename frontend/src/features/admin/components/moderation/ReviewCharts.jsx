import { Star } from "lucide-react";
import { ReportCard, ReportSelect } from "../AdminReportingLayout";
import AdminReportDonut from "../AdminReportDonut";
import AdminDataState from "../ui/AdminDataState";

export function RatingDistribution({ state }) {
    const points = state.stats.data?.distribution ?? [];
    const total = points.reduce((sum, point) => sum + point.count, 0);
    return <ReportCard title="Rating Distribution">
        <p>Visible reviews for the selected target and date range.</p>
        <AdminDataState {...state.stats} retry={state.retry} loadingLabel="Loading rating distribution" />
        <div className="athar-report-progress-list athar-rating-distribution">
            {points.map(({ rating, count }) => {
                const percentage = total ? Math.round(count * 1000 / total) / 10 : 0;
                const selected = Number(state.filters.rating) === rating && state.filters.visibility === "visible";
                return <button type="button" key={rating} aria-pressed={selected}
                    onClick={() => state.apply({ rating: selected ? "" : String(rating), visibility: selected ? "" : "visible", queue: "" })}>
                    <span className="athar-report-actions"><Star size={15} /> {rating} {rating === 1 ? "star" : "stars"}</span>
                    <span>{count} ({percentage}%)</span>
                    <progress value={percentage} max={100} aria-label={`${rating} star share`} />
                </button>;
            })}
        </div>
    </ReportCard>;
}

export function ReviewUsage({ request, retry, range, setRange }) {
    const data = request.data;
    return <ReportCard title="AI Usage" className="athar-ai-usage" actions={<ReportSelect label="Period" value={range} onChange={setRange}
        options={[["today", "Today"], ["7", "Last 7 Days"], ["30", "Last 30 Days"]]} />}>
        <AdminDataState {...request} retry={retry} loadingLabel="Loading AI usage" />
        {data && <>
            <div className="athar-report-donut-large"><AdminReportDonut total={data.total} totalLabel="Attempts" items={[
                { key: "success", label: "Successful", count: data.successful, color: "var(--athar-report-success)" },
                { key: "failed", label: "Failed", count: data.failed, color: "var(--athar-report-danger)" },
                ...(data.unresolved ? [{ key: "unresolved", label: "Unresolved", count: data.unresolved, color: "var(--athar-report-neutral)" }] : []),
            ]} /></div>
            <dl className="athar-usage-summary">
                <div><dt>Request success rate</dt><dd>{data.success_rate == null ? "—" : `${data.success_rate}%`}</dd><small>Successful ÷ resolved attempts</small></div>
                <div><dt>Admin overrides</dt><dd>{data.overrides}</dd><small>Recorded separately</small></div>
            </dl>
            <p className="athar-usage-note">Retries count as separate attempts. The rate measures request outcomes.</p>
            {data.total === 0 && <p>No AI requests in this period.</p>}
            {data.incomplete && <p role="status">Some usage entries could not be read.</p>}
        </>}
    </ReportCard>;
}
