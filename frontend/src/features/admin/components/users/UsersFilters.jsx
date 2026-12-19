import { Search, X, RotateCcw } from "lucide-react";
import AdminSelect from "../ui/AdminSelect";
import AdminDatePicker from "../ui/AdminDatePicker";
import { Input } from "../ui/Input";
import { ROLES, STATUSES } from "../../utils/userManagement";

export default function UsersFilters({
    filters, update, reset, invalidDate, statuses = STATUSES, showRoles = true,
    searchLabel = "Search users by name, email or phone", searchPlaceholder = "Search users...",
    dateFrom = "registered_from", dateTo = "registered_to", children, heading,
    tabOptions = showRoles ? ROLES : [], tabField = "role", showStatusSelect = true, showDates = true, resetWithDates = false,
}) {
    const resetButton = <button type="button" className="athar-reset" onClick={reset}>
        <RotateCcw size={15} aria-hidden="true" /> Reset filters
    </button>;

    return (
        <div className="athar-users-filters">
            <div className="athar-filter-line">
                {heading}
                {tabOptions.length > 0 && <div
                    className="athar-role-tabs"
                    role="group"
                    aria-label={`Filter by ${tabField}`}
                >
                    {tabOptions.map(([value, label]) => (
                        <button
                            type="button"
                            key={value}
                            aria-pressed={filters[tabField] === value}
                            onClick={() => update(tabField, value)}
                        >
                            {label}
                        </button>
                    ))}
                </div>}
                <div className="athar-search">
                    <Search
                        size={18}
                        aria-hidden="true"
                    />
                    <Input
                        aria-label={searchLabel}
                        placeholder={searchPlaceholder}
                        maxLength={255}
                        value={filters.search}
                        onChange={(event) => update("search", event.target.value)}
                    />
                    {filters.search && (
                        <button
                            type="button"
                            aria-label="Clear search"
                            className="athar-icon-button"
                            onClick={() => update("search", "")}
                        >
                            <X size={16} />
                        </button>
                    )}
                </div>
            </div>
            <div className="athar-filter-line secondary">
                {showStatusSelect && <div className="athar-filter-field athar-status-field">
                    <span>Status</span>
                    <AdminSelect
                        label="Status"
                        value={filters.status}
                        options={statuses}
                        onChange={(value) => update("status", value)}
                    />
                </div>}
                {children}
                {showDates && <div className="athar-date-filters" data-with-reset={resetWithDates || undefined}>
                    <div className="athar-filter-field">
                        <span>From (UTC)</span>
                        <AdminDatePicker
                            label="From (UTC)"
                            value={filters[dateFrom]}
                            onChange={(value) => update(dateFrom, value)}
                            invalid={!!invalidDate}
                            describedBy={invalidDate ? "athar-date-error" : undefined}
                        />
                    </div>
                    <div className="athar-filter-field">
                        <span>To (UTC)</span>
                        <AdminDatePicker
                            label="To (UTC)"
                            value={filters[dateTo]}
                            onChange={(value) => update(dateTo, value)}
                            invalid={!!invalidDate}
                            describedBy={invalidDate ? "athar-date-error" : undefined}
                        />
                    </div>
                    {resetWithDates && resetButton}
                </div>}
                {(!showDates || !resetWithDates) && resetButton}
            </div>
            {invalidDate && (
                <p
                    id="athar-date-error"
                    role="alert"
                    className="athar-error-text"
                >
                    {invalidDate}
                </p>
            )}
        </div>
    );
}
