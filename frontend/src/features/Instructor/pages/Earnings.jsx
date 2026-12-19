import { useEffect, useMemo, useState } from "react";
import { fetchInstructorEarnings } from "../api/earningsApi";
import "../styles/courses.css";

const PAGE_SIZE = 10;

export default function Earnings() {
  const [filters, setFilters] = useState({ course_id: "", from_date: "", to_date: "", status: "", page: 1 });
  const [reload, setReload] = useState(0);
  const [result, setResult] = useState({ key: "", data: null, error: "" });
  const query = useMemo(() => {
    const params = Object.fromEntries(Object.entries({ ...filters, per_page: PAGE_SIZE }).filter(([, value]) => value !== ""));
    const search = new URLSearchParams(params).toString();
    return { params, key: search };
  }, [filters]);

  useEffect(() => {
    const controller = new AbortController();
    fetchInstructorEarnings(query.params, controller.signal)
      .then((data) => {
        if (!controller.signal.aborted) setResult({ key: query.key, data, error: "" });
      })
      .catch((error) => {
        if (!controller.signal.aborted) setResult({ key: query.key, data: null, error: error.response?.data?.message || "Could not load earnings." });
      });
    return () => controller.abort();
  }, [query, reload]);

  const current = result.key === query.key ? result.data : null;
  const loading = !current && result.key !== query.key;
  const error = !current && result.key === query.key ? result.error : "";

  function changeFilter(name, value) {
    setFilters((currentFilters) => ({ ...currentFilters, [name]: value, page: 1 }));
  }

  return <div className="instructor-page">
    <header className="page-heading"><div><small>INSTRUCTOR WORKSPACE</small><h1>Earnings</h1><p>Verified one-time course purchases. No net payout balance is calculated.</p></div></header>

    <section className="course-filters" aria-label="Filter transactions">
      <label>Course<select value={filters.course_id} onChange={(event) => changeFilter("course_id", event.target.value)}><option value="">All courses</option>{(current?.courses || result.data?.courses || []).map((course) => <option key={course.id} value={course.id}>{course.title}</option>)}</select></label>
      <label>From date<input type="date" value={filters.from_date} onChange={(event) => changeFilter("from_date", event.target.value)} /></label>
      <label>To date<input type="date" value={filters.to_date} onChange={(event) => changeFilter("to_date", event.target.value)} min={filters.from_date || undefined} /></label>
      <label>Status<select value={filters.status} onChange={(event) => changeFilter("status", event.target.value)}><option value="">All statuses</option><option value="paid">Paid</option><option value="pending">Pending</option><option value="failed">Failed</option></select></label>
      <button type="button" onClick={() => setFilters({ course_id: "", from_date: "", to_date: "", status: "", page: 1 })}>Clear filters</button>
    </section>

    {loading && <p className="instructor-state" role="status">Loading filtered earnings…</p>}
    {error && <p className="instructor-state error" role="alert">{error} <button onClick={() => setReload((value) => value + 1)}>Retry</button></p>}

    {current && <>
      <section className="instructor-stats" aria-label="Confirmed sales summary">
        <article className="stat-card"><small>Confirmed purchases</small><strong>{current.summary.confirmed_purchase_count}</strong></article>
        {current.summary.gross_paid_sales.map((sale) => <article className="stat-card" key={sale.currency}><small>Gross paid sales · {sale.currency}</small><strong>{sale.currency} {formatMoney(sale.gross_paid_sales)}</strong></article>)}
      </section>

      <section className="instructor-panel"><h2>Paid sales by course</h2><p>Totals remain grouped by currency.</p>
        {current.course_sales.length ? <div className="payments-table-wrap"><table className="payments-table"><thead><tr><th>Course</th><th>Confirmed purchases</th><th>Gross paid sales</th><th>Currency</th></tr></thead><tbody>{current.course_sales.map((sale) => <tr key={`${sale.course_id}-${sale.currency}`}><td>{sale.course_title}</td><td>{sale.confirmed_purchases}</td><td>{sale.currency} {formatMoney(sale.gross_paid_sales)}</td><td>{sale.currency}</td></tr>)}</tbody></table></div> : <p className="empty-state">No confirmed paid sales match these filters.</p>}
      </section>

      <section className="instructor-panel"><h2>Transaction history</h2>
        {current.transactions.data.length ? <div className="payments-table-wrap"><table className="payments-table"><thead><tr><th>Date</th><th>Course</th><th>Amount</th><th>Currency</th><th>Status</th></tr></thead><tbody>{current.transactions.data.map((transaction) => <tr key={transaction.id}><td>{new Date(transaction.paid_at).toLocaleString()}</td><td>{transaction.course_title}</td><td>{formatMoney(transaction.amount)}</td><td>{transaction.currency.toUpperCase()}</td><td>{transaction.status}</td></tr>)}</tbody></table></div> : <p className="empty-state">No transactions match these filters.</p>}
        <div className="pagination"><button disabled={!current.transactions.prev_page_url} onClick={() => setFilters((value) => ({ ...value, page: value.page - 1 }))}>Previous</button><span>Page {current.transactions.current_page} of {current.transactions.last_page || 1} · {current.transactions.total} transactions</span><button disabled={!current.transactions.next_page_url} onClick={() => setFilters((value) => ({ ...value, page: value.page + 1 }))}>Next</button></div>
      </section>
    </>}
  </div>;
}

function formatMoney(value) {
  const match = String(value ?? "0").match(/^(\d+)(?:\.(\d+))?$/);
  if (!match) return "0.00";
  return `${match[1]}.${(match[2] ?? "").padEnd(2, "0").slice(0, 2)}`;
}
