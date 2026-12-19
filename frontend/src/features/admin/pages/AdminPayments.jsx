import { useCallback, useEffect, useMemo, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import { Clock, CreditCard, Download, Wallet } from "lucide-react";
import { toast } from "sonner";
import AdminPageHeader from "../components/ui/AdminPageHeader";
import AdminKpiCards from "../components/ui/AdminKpiCards";
import AdminStatusBadge from "../components/ui/AdminStatusBadge";
import AdminRowActions from "../components/ui/AdminRowActions";
import { Button } from "../components/ui/Button";
import { Spinner } from "../components/ui/Spinner";
import UsersFilters from "../components/users/UsersFilters";
import AdminReportingLayout, { ReportingScope, ReportSelect, ReportStudent, ReportTable } from "../components/AdminReportingLayout";
import { PaymentSidebar, RevenueTrend } from "../components/business/PaymentCharts";
import PaymentDetailsSheet from "../components/business/PaymentDetailsSheet";
import PaymentCourseSelect from "../components/business/PaymentCourseSelect";
import useAdminReporting from "../hooks/useAdminReporting";
import { exportPayments, listPayments, paymentDetails, paymentStats } from "../services/paymentsApi";
import { formatDate } from "../utils/userManagement";
import { money } from "../utils/reporting";

const initial = { search: "", status: "", course_id: "", currency: "", from: "", to: "", sort: "newest", page: 1, per_page: 15 };
const statuses = [["", "All statuses"], ["paid", "Paid"], ["pending", "Pending"], ["failed", "Failed"]];
const sorting = [["newest", "Newest first"], ["oldest", "Oldest first"], ["amount_desc", "Highest amount"], ["amount_asc", "Lowest amount"]];

export default function AdminPayments() {
    const { id } = useParams();
    const navigate = useNavigate();
    const state = useAdminReporting({ initial, scopeKeys: ["from", "to", "currency"], list: listPayments, statistics: paymentStats, details: paymentDetails, id });
    const [exporting, setExporting] = useState(false);
    const currentCourse = state.filters.course_id;
    const currentCurrency = state.filters.currency;
    const update = state.update;
    const stats = state.stats.data;
    const defaultCurrency = stats?.currencies?.[0] ?? stats?.currency.toLowerCase();
    const currencies = stats?.currencies.length ? stats.currencies : [currentCurrency || defaultCurrency || "usd"];

    useEffect(() => {
        if (!currentCurrency && defaultCurrency) update("currency", defaultCurrency);
    }, [currentCurrency, defaultCurrency, update]);

    const open = useCallback((target) => navigate(`/admin/payments/${target}`), [navigate]);
    const columns = useMemo(() => [
        { accessorKey: "id", header: "Transaction ID", cell: ({ row }) => `#${row.original.id}` },
        { id: "student", header: "Student", cell: ({ row }) => <ReportStudent student={row.original.student} /> },
        { id: "course", header: "Course", cell: ({ row }) => row.original.course.title },
        { accessorKey: "amount", header: "Amount", cell: ({ row }) => money(row.original.amount, row.original.currency) },
        { accessorKey: "currency", header: "Currency" },
        { accessorKey: "status", header: "Status", cell: ({ row }) => <AdminStatusBadge value={row.original.status} /> },
        { accessorKey: "created_at", header: "Checkout date (UTC)", cell: ({ row }) => formatDate(row.original.created_at) },
        { id: "actions", header: "Actions", cell: ({ row }) => <AdminRowActions label={`Actions for transaction ${row.original.id}`} onOpen={() => open(row.original.id)} /> },
    ], [open]);

    const tableFiltered = !!(state.filters.search || state.filters.status || currentCourse);
    const resetTable = () => state.apply({ search: "", status: "", course_id: "", sort: "newest" });
    const emptyMessage = tableFiltered ? "No matching transactions" : state.filters.from || state.filters.to || currencies.length > 1
        ? "No transactions in this reporting scope" : "No transactions recorded";
    const cards = [
        { key: "revenue", label: "Total Revenue", icon: Wallet, format: (value) => money(value, stats?.currency ?? "USD"), caption: "Paid course transactions", visualization: "none", featured: true },
        { key: "paid", label: "Paid Payments", icon: CreditCard, filter: "paid" },
        { key: "pending", label: "Pending Payments", icon: Clock, filter: "pending" },
    ];

    async function download() {
        setExporting(true);
        try { await exportPayments(state.params); }
        catch { toast.error("Unable to export transactions."); }
        finally { setExporting(false); }
    }

    return <div className="athar-users-page">
        <AdminPageHeader title="Payments" headingId="athar-payments-heading" description="Monitor course payments and revenue.">
            <Button className="athar-export-button" onClick={download} disabled={exporting || state.searchPending || state.list.loading || !state.list.data?.meta.total}>
                {exporting ? <Spinner /> : <Download size={18} />} {exporting ? "Exporting..." : "Export Payments"}
            </Button>
        </AdminPageHeader>
        <AdminReportingLayout main={<>
            <AdminKpiCards request={state.stats} retry={state.retry} sectionLabel="Payment statistics" population="transactions"
                cards={cards} status={state.filters.status} onSelect={(value) => state.update("status", state.filters.status === value ? "" : value)} />
            <ReportingScope state={state}>
                <ReportSelect label="Currency" value={currentCurrency || currencies[0]} options={currencies.map((code) => [code, code.toUpperCase()])}
                    disabled={state.stats.loading && !currentCurrency} onChange={(value) => state.update("currency", value)} />
            </ReportingScope>
            <RevenueTrend state={state} />
            <ReportTable state={state} label="Transactions" columns={columns} selectedId={id} onOpen={open}
                emptyMessage={emptyMessage} resetTable={tableFiltered ? resetTable : undefined}>
                <UsersFilters filters={state.filters} update={state.update} reset={resetTable}
                    heading={<h2 className="athar-report-table-title">Transactions</h2>}
                    showRoles={false} showDates={false} statuses={statuses}
                    searchLabel="Search transactions" searchPlaceholder="Search transactions...">
                    <PaymentCourseSelect value={currentCourse} onChange={(value) => state.update("course_id", value)} />
                    <ReportSelect label="Sort" value={state.filters.sort} options={currentCurrency ? sorting : sorting.slice(0, 2)} onChange={(value) => state.update("sort", value)} />
                </UsersFilters>
            </ReportTable>
        </>} side={<PaymentSidebar state={state} />} />
        <PaymentDetailsSheet id={id} state={state} onClose={() => navigate("/admin/payments", { replace: true })} />
    </div>;
}
