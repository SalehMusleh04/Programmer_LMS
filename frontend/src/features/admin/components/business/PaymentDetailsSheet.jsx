import { BookOpen, CalendarDays, Clock, CreditCard, Fingerprint, Receipt } from "lucide-react";
import AdminDetailsSheet, { AdminFact } from "../ui/AdminDetailsSheet";
import AdminDataState from "../ui/AdminDataState";
import AdminStatusBadge from "../ui/AdminStatusBadge";
import { ReportStudent } from "../AdminReportingLayout";
import { formatDate } from "../../utils/userManagement";
import { money } from "../../utils/reporting";

export default function PaymentDetailsSheet({ id, state, onClose }) {
    const payment = state.detail.data;
    return <AdminDetailsSheet open={!!id} onClose={onClose} title="Payment Details"
        description="View transaction, student, course, and Stripe details."
        returnFocus={() => document.querySelector("#athar-payments-heading")}>
        {!state.validId ? <AdminDataState empty message="Invalid transaction ID" /> :
            <AdminDataState {...state.detail} loadingLabel="Loading payment details" retry={state.retry} />}
        {payment && <>
            <div className="athar-user-profile"><div>
                <h3>Transaction #{payment.id}</h3><p>{money(payment.amount, payment.currency)}</p>
                <AdminStatusBadge value={payment.status} />
            </div></div>
            <section className="athar-sheet-section">
                <h3><span className="athar-section-icon"><BookOpen size={20} /></span>Student and Course</h3>
                <div className="athar-contact-card"><ReportStudent student={payment.student} /></div>
                <div className="athar-fact-grid">
                    <AdminFact icon={BookOpen} label="Course" value={payment.course.title} />
                    <AdminFact icon={CreditCard} label="Currency" value={payment.currency} />
                </div>
            </section>
            <section className="athar-sheet-section">
                <h3><span className="athar-section-icon"><Receipt size={20} /></span>Transaction Information</h3>
                <div className="athar-fact-grid">
                    <AdminFact icon={CalendarDays} label="Checkout created (UTC)" value={formatDate(payment.created_at)} />
                    <AdminFact icon={Clock} label="Last updated (UTC)" value={formatDate(payment.updated_at)} />
                </div>
                <div className="athar-contact-card athar-report-description">
                    <AdminFact icon={Fingerprint} label="Stripe Session ID" value={payment.stripe_session_id} copyable />
                    <AdminFact icon={Fingerprint} label="Stripe Payment Intent ID" value={payment.stripe_payment_intent_id} copyable />
                </div>
            </section>
        </>}
    </AdminDetailsSheet>;
}
