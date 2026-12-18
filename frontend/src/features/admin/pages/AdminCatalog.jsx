import { useCallback, useEffect, useMemo, useState } from "react";
import { createPortal } from "react-dom";
import { useNavigate, useParams } from "react-router-dom";
import { Archive, BookOpen, CheckCircle2, Clock, Download, Folder, FolderCheck, FolderOpen, Plus } from "lucide-react";
import { motion, useReducedMotion } from "motion/react";
import { Toaster, toast } from "sonner";
import CatalogDetailsSheet from "../components/catalog/CatalogDetailsSheet";
import AdminConfirmDialog from "../components/ui/AdminConfirmDialog";
import AdminDataState from "../components/ui/AdminDataState";
import AdminDataTable from "../components/ui/AdminDataTable";
import AdminKpiCards from "../components/ui/AdminKpiCards";
import AdminPagination from "../components/ui/AdminPagination";
import AdminSelect from "../components/ui/AdminSelect";
import { Button } from "../components/ui/Button";
import { Input } from "../components/ui/Input";
import { Spinner } from "../components/ui/Spinner";
import { UserBadge } from "../components/users/UserIdentity";
import UserActionsMenu from "../components/users/UserActionsMenu";
import UsersFilters from "../components/users/UsersFilters";
import useAdminPortal from "../hooks/useAdminPortal";
import useAdminRequest from "../hooks/useAdminRequest";
import useAdminTheme from "../hooks/useAdminTheme";
import { deleteCategory, downloadCatalog, getCatalog, listCatalog, saveCategory, unpublishCourse } from "../services/catalogApi";
import { errorMessage, formatDate, titleCase } from "../utils/userManagement";
import "../styles/admin-users.css";

const commonFilters = { search: "", created_from: "", created_to: "", page: 1, per_page: 15 };
const courseFilters = { ...commonFilters, category_id: "", status: "", level: "", min_price: "", max_price: "", min_rating: "" };
const categoryFilters = { ...commonFilters, usage: "" };
const courseTabs = [["", "All Courses"], ["published", "Published"], ["draft", "Draft"], ["archived", "Archived"]];
const categoryTabs = [["", "All Categories"], ["used", "Used"], ["unused", "Unused"]];
const levels = [["", "All levels"], ...["beginner", "intermediate", "advanced"].map((value) => [value, titleCase(value)])];
const ratings = [["", "All ratings"], ...[1, 2, 3, 4, 5].map((value) => [value, `${value}+ stars`])];
const categoryCards = [
    { key: "total", label: "Total Categories", icon: Folder, filter: "" },
    { key: "used", label: "Used Categories", icon: FolderCheck, filter: "used" },
    { key: "unused", label: "Unused Categories", icon: FolderOpen, filter: "unused" },
];
const courseCards = [
    { key: "total", label: "Total Courses", icon: BookOpen, filter: "" },
    { key: "published", label: "Published Courses", icon: CheckCircle2, filter: "published" },
    { key: "draft", label: "Draft Courses", icon: Clock, filter: "draft" },
    { key: "archived", label: "Archived Courses", icon: Archive, filter: "archived" },
];
const actions = {
    create: { title: "Create category", label: "Create Category", description: "Enter a unique category name." },
    rename: { title: "Rename category", label: "Save Name", description: "A slug is generated from the new name." },
    delete: { title: "Delete category?", label: "Delete Category", description: "This unused category will be permanently deleted.", danger: true },
    unpublish: { title: "Unpublish course?", label: "Unpublish Course", description: "This course will return to draft.", danger: true },
};

function SelectField({ label, field, options, filters, update }) {
    return <div className="athar-filter-field"><span>{label}</span>
        <AdminSelect label={label} value={filters[field]} options={options} onChange={(value) => update(field, value)} />
    </div>;
}

function CatalogTable({ list, selectedId, title, category, open, update, reset, retry, searchPending, validationError }) {
    const nameOf = (item) => category ? item.name : item.title || "Untitled course";
    const statusOf = (item) => category ? (item.courses_count ? "used" : "unused") : item.status;
    const titleButton = (item) => <button type="button" className="athar-user-cell"
        onClick={(event) => { event.stopPropagation(); open(item.id); }}><span><strong>{nameOf(item)}</strong></span></button>;
    const menu = (item) => <UserActionsMenu user={{ id: item.id, name: nameOf(item) }} onOpen={open} />;
    const columns = [
        { id: "name", header: category ? "Category" : "Course", cell: ({ row }) => titleButton(row.original) },
        ...(category ? [
            { accessorKey: "slug", header: "Slug" },
            { accessorKey: "courses_count", header: "Courses" },
        ] : [
            { id: "instructor", header: "Instructor", cell: ({ row }) => row.original.instructor?.name || "—" },
            { id: "category", header: "Category", cell: ({ row }) => row.original.category?.name || "—" },
            { accessorKey: "level", header: "Level", cell: ({ getValue }) => titleCase(getValue()) },
            { accessorKey: "price", header: "Price (USD)", cell: ({ getValue }) => getValue() ?? "—" },
            { accessorKey: "reviews_avg_rating", header: "Rating", cell: ({ getValue }) => getValue() == null ? "—" : Number(getValue()).toFixed(2) },
        ]),
        { id: "status", header: category ? "Usage" : "Status", cell: ({ row }) => <UserBadge value={statusOf(row.original)} /> },
        { accessorKey: "created_at", header: "Created (UTC)", cell: ({ getValue }) => formatDate(getValue()) },
        { id: "actions", header: "Actions", cell: ({ row }) => menu(row.original) },
    ];

    if (validationError) return null;
    if (searchPending || list.loading || list.error) return <AdminDataState
        loading={searchPending || list.loading} loadingLabel={`Loading ${title.toLowerCase()}`} error={list.error} retry={retry} />;
    if (!list.data) return null;
    const { data, meta } = list.data;
    return <>
        {!data.length ? <AdminDataState empty message={`No ${title.toLowerCase()} found`} onReset={reset} /> : <>
            <div className="athar-desktop-table">
                <AdminDataTable data={data} columns={columns} selectedId={selectedId} onOpen={open} caption={title} />
            </div>
            <div className="athar-mobile-users">
                {data.map((item) => <article className="athar-mobile-user" key={item.id} data-selected={String(item.id) === selectedId}>
                    <div className="athar-mobile-user-head">{titleButton(item)}{menu(item)}</div>
                    <div className="athar-mobile-user-meta"><UserBadge value={statusOf(item)} /><span>{formatDate(item.created_at)}</span></div>
                    <small>{category ? `${item.courses_count} courses · ${item.slug}`
                        : [item.instructor?.name, item.category?.name, titleCase(item.level), item.price != null && `USD ${item.price}`,
                            item.reviews_avg_rating != null && `${Number(item.reviews_avg_rating).toFixed(2)}/5`].filter(Boolean).join(" · ")}</small>
                </article>)}
            </div>
        </>}
        <AdminPagination meta={meta} label={title} onPage={(page) => update("page", page)} onPageSize={(size) => update("per_page", size)} />
    </>;
}

export default function AdminCatalog({ scope }) {
    const { id } = useParams();
    const navigate = useNavigate();
    const portal = useAdminPortal();
    const { theme } = useAdminTheme();
    const reduced = useReducedMotion();
    const category = scope === "categories";
    const title = category ? "Categories" : "Courses";
    const defaults = category ? categoryFilters : courseFilters;
    const statusField = category ? "usage" : "status";
    const [filters, setFilters] = useState(defaults);
    const [search, setSearch] = useState("");
    const [revision, setRevision] = useState(0);
    const [action, setAction] = useState(null);
    const [name, setName] = useState("");
    const [busy, setBusy] = useState(false);
    const [exporting, setExporting] = useState(false);
    const [actionError, setActionError] = useState("");
    const invalidDate = filters.created_from && filters.created_to && filters.created_from > filters.created_to
        ? "End date must be on or after the start date." : "";
    const invalidPrice = filters.min_price !== "" && filters.max_price !== ""
        && Number(filters.min_price) > Number(filters.max_price) ? "Maximum price must be at least the minimum price." : "";
    const searchPending = filters.search !== search;

    useEffect(() => {
        const timeout = setTimeout(() => setSearch(filters.search), 300);
        return () => clearTimeout(timeout);
    }, [filters.search]);

    const applied = useMemo(() => ({ ...filters, search }), [filters, search]);
    const list = useAdminRequest(useCallback((signal) => { void revision; return listCatalog(scope, applied, signal); },
        [scope, applied, revision]), !searchPending && !invalidDate && !invalidPrice);
    const exportDisabled = exporting || searchPending || list.loading || !!list.error || !!invalidDate || !!invalidPrice || !list.data?.meta?.total;
    const statistics = useAdminRequest(useCallback((signal) => { void revision; return getCatalog(scope, "statistics", signal); }, [scope, revision]));
    const details = useAdminRequest(useCallback((signal) => { void revision; return getCatalog(scope, id, signal); }, [scope, id, revision]), /^\d+$/.test(id || ""));
    const options = useAdminRequest(useCallback((signal) => { void revision; return getCatalog("categories", "options", signal); }, [revision]), !category);
    const reload = () => setRevision((value) => value + 1);
    const open = (itemId) => navigate(`/admin/${scope}/${itemId}`);
    const close = () => navigate(`/admin/${scope}`, { replace: true });
    const reset = () => setFilters((old) => ({ ...defaults, per_page: old.per_page }));
    const update = (field, value) => setFilters((old) => ({ ...old, [field]: value, page: field === "page" ? value : 1 }));

    async function exportResults() {
        if (exportDisabled) return;
        setExporting(true);
        try {
            await downloadCatalog(scope, applied);
            toast.success("CSV download started.");
        } catch (error) {
            toast.error(errorMessage(error));
        } finally {
            setExporting(false);
        }
    }

    function requestAction(type, item) {
        setAction({ type, item });
        setName(type === "rename" ? item.name : "");
        setActionError("");
    }

    async function confirmAction() {
        if (!action || busy) return;
        const { type, item } = action;
        setActionError("");
        if ((type === "rename" || type === "create") && !name.trim()) {
            setActionError("Enter a category name.");
            return;
        }
        setBusy(true);
        try {
            if (type === "delete") await deleteCategory(item.id);
            else if (type === "unpublish") await unpublishCourse(item.id);
            else await saveCategory(item?.id, name.trim());

            toast.success({ create: "Category created.", rename: "Category renamed.", delete: "Category deleted.", unpublish: "Course moved to draft." }[type]);
            setAction(null);
            if (type === "delete") close();
            update("page", 1);
            reload();
        } catch (error) {
            setActionError(error.response?.data?.errors?.name?.[0]
                || (error.response?.status === 409 && error.response.data?.message) || errorMessage(error));
        } finally {
            setBusy(false);
        }
    }

    const initial = reduced ? false : { opacity: 0, y: 8 };
    const animate = { opacity: 1, y: 0 };
    const confirmation = <AdminConfirmDialog confirmation={action && { user: action.item }}
        options={action && actions[action.type]} busy={busy} onClose={() => { if (!busy) setAction(null); }} onConfirm={confirmAction}>
        {action && ["create", "rename"].includes(action.type) && <label className="athar-filter-field">
            <span>Name</span><Input maxLength={255} value={name} disabled={busy} onChange={(event) => setName(event.target.value)}
                onKeyDown={(event) => { if (event.key === "Enter") confirmAction(); }} />
        </label>}
        {actionError && <p className="athar-error-text" role="alert">{actionError}</p>}
    </AdminConfirmDialog>;

    return <div className="athar-users-page">
        <motion.header className="athar-panel athar-users-header" initial={initial} animate={animate} transition={{ duration: reduced ? 0 : .4 }}>
            <div><h1 id="athar-users-heading" tabIndex={-1}>{title}</h1>
                <p>{category ? "Manage the categories used by courses." : "Review platform courses and their publication status."}</p>
            </div>
            <div className="adm:flex adm:flex-wrap adm:gap-3">
                {category && <Button className="athar-export-button" onClick={() => requestAction("create")}><Plus size={18} /> Create Category</Button>}
                <Button className="athar-export-button" disabled={exportDisabled} onClick={exportResults}>
                    {exporting ? <Spinner /> : <Download size={18} />} {exporting ? "Exporting..." : `Export ${title}`}
                </Button>
            </div>
        </motion.header>
        <AdminKpiCards request={statistics} retry={reload} cards={category ? categoryCards : courseCards}
            sectionLabel={`${title} statistics`} trend="created" trendLabel="Created" population={scope}
            status={filters[statusField]} onSelect={(value) => update(statusField, value)} />
        <motion.section className="athar-panel athar-users-table-panel" aria-label={`${title} listing`}
            initial={initial} animate={animate} transition={{ duration: reduced ? 0 : .25 }}>
            <UsersFilters filters={filters} update={update} reset={reset} invalidDate={invalidDate}
                tabField={statusField} tabOptions={category ? categoryTabs : courseTabs}
                resetWithDates={!category} showStatusSelect={false} searchPlaceholder={`Search ${scope}...`}
                searchLabel={category ? "Search categories by name" : "Search courses by title or instructor"} dateFrom="created_from" dateTo="created_to">
                {!category && <>
                    {options.error ? <Button variant="outline" onClick={reload}>Retry categories</Button>
                        : <SelectField field="category_id" label="Category" filters={filters} update={update}
                            options={[["", options.loading ? "Loading categories..." : "All categories"], ...(options.data ?? []).map((item) => [item.id, item.name])]} />}
                    <SelectField field="level" label="Level" options={levels} filters={filters} update={update} />
                    <SelectField field="min_rating" label="Minimum rating" options={ratings} filters={filters} update={update} />
                    {[["min_price", "Minimum price (USD)"], ["max_price", "Maximum price (USD)"]].map(([field, label]) =>
                        <label className="athar-filter-field" key={field}><span>{label}</span>
                            <Input className="adm:w-28" type="number" min="0" max="999999.99" step="0.01" value={filters[field]}
                                onChange={(event) => update(field, event.target.value)} />
                        </label>)}
                </>}
            </UsersFilters>
            {invalidPrice && <p className="athar-error-text" role="alert">{invalidPrice}</p>}
            <CatalogTable list={list} selectedId={id} title={title} category={category} open={open} update={update} reset={reset} retry={reload}
                searchPending={searchPending} validationError={invalidDate || invalidPrice} />
        </motion.section>
        <CatalogDetailsSheet scope={scope} id={id} details={details} onClose={close} retry={reload} busy={busy} onAction={requestAction}>
            {id && confirmation}
        </CatalogDetailsSheet>
        {!id && confirmation}
        {portal && createPortal(<Toaster theme={theme} richColors position="bottom-right" closeButton />, portal)}
    </div>;
}
