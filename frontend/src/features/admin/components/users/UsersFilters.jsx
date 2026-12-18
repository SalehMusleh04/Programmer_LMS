import { Search, X, RotateCcw } from "lucide-react";
import AdminSelect from "../ui/AdminSelect";
import AdminDatePicker from "../ui/AdminDatePicker";
import { Input } from "../ui/Input";
import { ROLES, STATUSES } from "../../utils/userManagement";

export default function UsersFilters({ filters, update, reset, invalidDate }) {
    return (
        <div className="athar-users-filters">
            <div className="athar-filter-line">
                <div
                    className="athar-role-tabs"
                    role="group"
                    aria-label="Filter by role"
                >
                    {ROLES.map(([value, label]) => (
                        <button
                            type="button"
                            key={value}
                            aria-pressed={filters.role === value}
                            onClick={() => update("role", value)}
                        >
                            {label}
                        </button>
                    ))}
                </div>
                <div className="athar-search">
                    <Search
                        size={18}
                        aria-hidden="true"
                    />
                    <Input
                        aria-label="Search users by name, email or phone"
                        placeholder="Search users..."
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
                <div className="athar-filter-field athar-status-field">
                    <span>Status</span>
                    <AdminSelect
                        label="Status"
                        value={filters.status}
                        options={STATUSES}
                        onChange={(value) => update("status", value)}
                    />
                </div>
                <div className="athar-date-filters">
                    <div className="athar-filter-field">
                        <span>From (UTC)</span>
                        <AdminDatePicker
                            label="From (UTC)"
                            value={filters.registered_from}
                            onChange={(value) => update("registered_from", value)}
                            invalid={!!invalidDate}
                            describedBy={invalidDate ? "athar-date-error" : undefined}
                        />
                    </div>
                    <div className="athar-filter-field">
                        <span>To (UTC)</span>
                        <AdminDatePicker
                            label="To (UTC)"
                            value={filters.registered_to}
                            onChange={(value) => update("registered_to", value)}
                            invalid={!!invalidDate}
                            describedBy={invalidDate ? "athar-date-error" : undefined}
                        />
                    </div>
                </div>
                <button
                    type="button"
                    className="athar-reset"
                    onClick={reset}
                >
                    <RotateCcw
                        size={15}
                        aria-hidden="true"
                    />{" "}
                    Reset filters
                </button>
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
