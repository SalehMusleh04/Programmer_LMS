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
import UsersKpis from "../components/users/UsersKpis";
import UsersFilters from "../components/users/UsersFilters";
import UsersTable from "../components/users/UsersTable";
import UserDetailsSheet from "../components/users/UserDetailsSheet";
import "../styles/admin-users.css";

export default function AdminUsers() {
    const { id } = useParams();
    const portal = useAdminPortal();
    const navigate = useNavigate();
    const { theme } = useAdminTheme();
    const reduced = useReducedMotion();
    const state = useUserManagement(id);
    const openUser = useCallback((userId) => navigate(`/admin/users/${userId}`), [navigate]);
    const closeUser = () => navigate("/admin/users", { replace: true });
    const confirmation = <AdminConfirmDialog confirmation={state.confirmation} busy={state.busy}
        onClose={state.dismissConfirmation} onConfirm={state.confirmAction} />;
    const exportDisabled = state.exporting || state.searchPending || state.list.loading || !!state.list.error || !!state.invalidDate || !state.list.data?.meta?.total;

    return (
        <div className="athar-users-page">
            <motion.header className="athar-panel athar-users-header" initial={reduced ? false : { opacity: 0, y: 8 }} animate={{ opacity: 1, y: 0 }} transition={{ duration: reduced ? 0 : .4 }}>
                <div><h1 id="athar-users-heading" tabIndex={-1}>Users</h1><p>Manage platform accounts and access.</p></div>
                <Button className="athar-export-button" disabled={exportDisabled} onClick={state.exportResults}>
                    {state.exporting ? <Spinner /> : <Download size={18} />} {state.exporting ? "Exporting..." : "Export Users"}
                </Button>
            </motion.header>
            <UsersKpis request={state.statistics} status={state.filters.status} onSelect={(value) => state.updateFilter("status", value)} retry={state.reload} />
            <motion.section className="athar-panel athar-users-table-panel" aria-label="User listing" initial={reduced ? false : { opacity: 0, y: 8 }} animate={{ opacity: 1, y: 0 }} transition={{ duration: reduced ? 0 : .25 }}>
                <UsersFilters filters={state.filters} update={state.updateFilter} reset={state.resetFilters} invalidDate={state.invalidDate} />
                <UsersTable list={state.list} selectedId={id} onOpen={openUser} onAction={state.requestAction} update={state.updateFilter} reset={state.resetFilters} retry={state.reload} searchPending={state.searchPending} invalidDate={state.invalidDate} />
            </motion.section>
            <UserDetailsSheet open={!!id} onClose={closeUser} details={state.details} validId={state.validId} retry={state.reload} onAction={state.requestAction} busy={state.busy}>
                {id && confirmation}
            </UserDetailsSheet>
            {!id && confirmation}
            {portal && createPortal(<Toaster theme={theme} richColors position="bottom-right" closeButton />, portal)}
        </div>
    );
}
