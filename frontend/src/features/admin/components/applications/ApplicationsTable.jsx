import { useMemo } from "react";
import AdminDataTable from "../ui/AdminDataTable";
import AdminDataState from "../ui/AdminDataState";
import AdminPagination from "../ui/AdminPagination";
import UserActionsMenu from "../users/UserActionsMenu";
import { UserAvatar, UserBadge } from "../users/UserIdentity";
import { formatDate } from "../../utils/userManagement";

function Applicant({ application, onOpen }) {
    const { user, id } = application;
    return <button className="athar-user-cell" type="button" onClick={(event) => {
        event.stopPropagation();
        onOpen(id);
    }}>
        <UserAvatar user={{ ...user, avatar: user?.avatar_url }} />
        <span><strong>{user?.name || "Applicant unavailable"}</strong><small>{user?.email}</small></span>
    </button>;
}

function Actions({ application, onOpen }) {
    return <UserActionsMenu user={{ id: application.id, name: application.user?.name || "applicant" }}
        onOpen={onOpen} viewLabel="View application" />;
}

export default function ApplicationsTable({ state }) {
    const { list, searchPending, invalidDate, id, openApplication, updateFilter, resetFilters, retryList, filters } = state;
    const columns = useMemo(() => [
        { id: "applicant", header: "Applicant", cell: ({ row }) => <Applicant application={row.original} onOpen={openApplication} /> },
        { accessorKey: "specialization", header: "Specialization" },
        { accessorKey: "experience_years", header: "Experience (years)" },
        { accessorKey: "created_at", header: "Submitted at (UTC)", cell: ({ getValue }) => formatDate(getValue()) },
        { accessorKey: "status", header: "Status", cell: ({ getValue }) => <UserBadge value={getValue()} /> },
        { id: "actions", header: "Actions", cell: ({ row }) => <Actions application={row.original} onOpen={openApplication} /> },
    ], [openApplication]);

    if (invalidDate) return null;
    if (searchPending || list.loading || list.error || filters.page > list.data?.meta.last_page) {
        return <AdminDataState loading={!list.error} loadingLabel="Loading applications" error={list.error} retry={retryList} />;
    }
    if (!list.data) return null;
    const { data, meta } = list.data;
    return <>
        {data.length ? <>
            <div className="athar-desktop-table">
                <AdminDataTable data={data} columns={columns} selectedId={id} onOpen={openApplication} caption="Instructor applications" />
            </div>
            <div className="athar-mobile-users">
                {data.map((application) => <article key={application.id} className="athar-mobile-user" data-selected={application.id === id}>
                    <div className="athar-mobile-user-head">
                        <Applicant application={application} onOpen={openApplication} />
                        <Actions application={application} onOpen={openApplication} />
                    </div>
                    <div className="athar-mobile-user-meta">
                        <UserBadge value={application.status} /><span>{formatDate(application.created_at)}</span>
                    </div>
                    <small>{application.specialization} · {application.experience_years} years</small>
                </article>)}
            </div>
        </> : <AdminDataState empty message="No applications found" onReset={resetFilters} />}
        <AdminPagination meta={meta} label="Applications" onPage={(page) => updateFilter("page", page)}
            onPageSize={(size) => updateFilter("per_page", size)} />
    </>;
}
