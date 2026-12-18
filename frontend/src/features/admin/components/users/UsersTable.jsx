import { useMemo } from "react";
import AdminDataTable from "../ui/AdminDataTable";
import AdminPagination from "../ui/AdminPagination";
import AdminDataState from "../ui/AdminDataState";
import { UserAvatar, UserBadge } from "./UserIdentity";
import UserActionsMenu from "./UserActionsMenu";
import { formatDate } from "../../utils/userManagement";

export default function UsersTable({ label = "Users", list, selectedId, onOpen, onAction, update, reset, retry, searchPending, invalidDate }) {
    const columns = useMemo(() => [
        { id: "user", header: "User", cell: ({ row: { original: user } }) => (
            <button className="athar-user-cell" type="button" onClick={(event) => { event.stopPropagation(); onOpen(user.id); }}>
                <UserAvatar user={user} /><span><strong>{user.name}</strong><small>{user.email}</small></span>
            </button>
        ) },
        { accessorKey: "phone", header: "Phone", cell: ({ getValue }) => getValue() || "—" },
        { accessorKey: "role", header: "Role", cell: ({ getValue }) => <UserBadge value={getValue()} /> },
        { accessorKey: "status", header: "Status", cell: ({ getValue }) => <UserBadge value={getValue()} /> },
        { accessorKey: "created_at", header: "Joined date (UTC)", cell: ({ getValue }) => formatDate(getValue()) },
        { id: "actions", header: "Actions", cell: ({ row }) => <UserActionsMenu user={row.original} onOpen={onOpen} onAction={onAction} /> },
    ], [onOpen, onAction]);

    if (invalidDate) return null;
    if (searchPending || list.loading || list.error) return <AdminDataState loading={searchPending || list.loading} loadingLabel={`Loading ${label.toLowerCase()}`} error={list.error} retry={retry} />;
    if (!list.data) return null;
    const { data, meta } = list.data;
    return <>
        {!data.length ? <AdminDataState empty message={`No ${label.toLowerCase()} found`} onReset={reset} /> : <>
            <div className="athar-desktop-table">
                <AdminDataTable data={data} columns={columns} selectedId={selectedId} onOpen={onOpen} caption={label === "Users" ? "User accounts" : label} />
            </div>
            <div className="athar-mobile-users">
                {data.map((user) => <article className="athar-mobile-user" key={user.id} data-selected={String(user.id) === String(selectedId)}>
                    <div className="athar-mobile-user-head">
                        <button className="athar-user-cell" type="button" onClick={() => onOpen(user.id)}><UserAvatar user={user} /><span><strong>{user.name}</strong><small>{user.email}</small></span></button>
                        <UserActionsMenu user={user} onOpen={onOpen} onAction={onAction} />
                    </div>
                    <div className="athar-mobile-user-meta"><UserBadge value={user.role} /><UserBadge value={user.status} /><span>{formatDate(user.created_at)}</span></div>
                    <small>{user.phone || "No phone number"}</small>
                </article>)}
            </div>
        </>}
        <AdminPagination label={label} meta={meta} onPage={(page) => update("page", page)} onPageSize={(size) => update("per_page", size)} />
    </>;
}
