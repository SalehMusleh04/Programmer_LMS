import { useCallback } from "react";
import { createPortal } from "react-dom";
import useAdminPortal from "../hooks/useAdminPortal";
import { useNavigate, useParams } from "react-router-dom";
import { Download } from "lucide-react";
import { motion, useReducedMotion } from "motion/react";
import { Toaster } from "sonner";
import useAdminTheme from "../hooks/useAdminTheme";
import useUserManagement from "../hooks/useUserManagement";
import { Button } from "../components/ui/Button";
import { Spinner } from "../components/ui/Spinner";
import AdminConfirmDialog from "../components/ui/AdminConfirmDialog";
import AdminSelect from "../components/ui/AdminSelect";
import UsersKpis from "../components/users/UsersKpis";
import UsersFilters from "../components/users/UsersFilters";
import UsersTable from "../components/users/UsersTable";
import UserDetailsSheet from "../components/users/UserDetailsSheet";
import { STATUSES } from "../utils/userManagement";
import "../styles/admin-users.css";

const accountLabels = {
    users: ["Users", "Manage platform accounts and access.", "User Details"],
    instructors: ["Instructors", "Manage instructor accounts and access.", "Instructor Details"],
    students: ["Students", "Manage student accounts and access.", "Student Details"],
};

const ratingOptions = [["", "All ratings"], ...[1, 2, 3, 4, 5].map((rating) => [rating, `${rating}+ stars`])];

export default function AdminUsers({ scope = "users" }) {
    const { id } = useParams();
    const portal = useAdminPortal();
    const navigate = useNavigate();
    const { theme } = useAdminTheme();
    const reduced = useReducedMotion();
    const state = useUserManagement(id, scope);
    const [title, description, detailTitle] = accountLabels[scope];
    const openUser = useCallback((userId) => navigate(`/admin/${scope}/${userId}`), [navigate, scope]);
    const closeUser = () => {
        state.clearDetailPages();
        navigate(`/admin/${scope}`, { replace: true });
    };
    const confirmation = <AdminConfirmDialog confirmation={state.confirmation} busy={state.busy}
        onClose={state.dismissConfirmation} onConfirm={state.confirmAction} />;
    const exportDisabled = state.exporting || state.searchPending || state.list.loading || !!state.list.error || !!state.invalidDate || !state.list.data?.meta?.total;

    return (
        <div className="athar-users-page">
            <motion.header className="athar-panel athar-users-header" initial={reduced ? false : { opacity: 0, y: 8 }} animate={{ opacity: 1, y: 0 }} transition={{ duration: reduced ? 0 : .4 }}>
                <div><h1 id="athar-users-heading" tabIndex={-1}>{title}</h1><p>{description}</p></div>
                <Button className="athar-export-button" disabled={exportDisabled} onClick={state.exportResults}>
                    {state.exporting ? <Spinner /> : <Download size={18} />} {state.exporting ? "Exporting..." : `Export ${title}`}
                </Button>
            </motion.header>
            <UsersKpis request={state.statistics} status={state.filters.status} onSelect={(value) => state.updateFilter("status", value)} retry={state.reload} label={title} />
            <motion.section className="athar-panel athar-users-table-panel" aria-label={`${title} listing`} initial={reduced ? false : { opacity: 0, y: 8 }} animate={{ opacity: 1, y: 0 }} transition={{ duration: reduced ? 0 : .25 }}>
                <UsersFilters filters={state.filters} update={state.updateFilter} reset={state.resetFilters} invalidDate={state.invalidDate}
                    tabOptions={scope === "users" ? undefined : [["", `All ${title}`], ...STATUSES.slice(1)]}
                    tabField={scope === "users" ? "role" : "status"} showStatusSelect={scope === "users"}
                    searchLabel={`Search ${scope} by name, email or phone`} searchPlaceholder={`Search ${scope}...`}>
                    {scope === "instructors" && <div className="athar-filter-field">
                        <span>Minimum rating</span>
                        <AdminSelect label="Minimum rating" value={state.filters.min_rating ?? ""} options={ratingOptions}
                            onChange={(value) => state.updateFilter("min_rating", value)} />
                    </div>}
                </UsersFilters>
                <UsersTable label={title} list={state.list} selectedId={id} onOpen={openUser} onAction={state.requestAction} update={state.updateFilter} reset={state.resetFilters} retry={state.reload} searchPending={state.searchPending} invalidDate={state.invalidDate} />
            </motion.section>
            <UserDetailsSheet open={!!id} onClose={closeUser} details={state.details} validId={state.validId} retry={state.reload} onAction={state.requestAction} busy={state.busy}
                title={detailTitle} onDetailPage={state.updateDetailPage}>
                {id && confirmation}
            </UserDetailsSheet>
            {!id && confirmation}
            {portal && createPortal(<Toaster theme={theme} richColors position="bottom-right" closeButton />, portal)}
        </div>
    );
}
