import test from "node:test";
import assert from "node:assert/strict";
import { DEFAULT_FILTERS, queryParams, dateRangeError, accountAction, percent, formatDate, errorMessage } from "../../src/features/admin/utils/userManagement.js";

test("list query uses backend parameter names and excludes empty filters", () => {
    assert.deepEqual(queryParams({ ...DEFAULT_FILTERS, search: "  Alice  ", role: "student" }), { search: "Alice", role: "student", page: 1, per_page: 15 });
});
test("export preserves active filters but does not include pagination", () => {
    assert.deepEqual(queryParams({ ...DEFAULT_FILTERS, status: "banned", page: 4, per_page: 100 }, true), { status: "banned" });
});
test("invalid date range is rejected before an API call", () => {
    assert.ok(dateRangeError({ registered_from: "2026-12-20", registered_to: "2026-12-18" }));
    assert.equal(dateRangeError({ registered_from: "2026-12-18", registered_to: "2026-12-18" }), "");
});
test("admin actions and status transitions respect backend permissions", () => {
    assert.equal(accountAction({ role: "admin", status: "active" }), null);
    assert.equal(accountAction({ role: "student", status: "active" }), "ban");
    assert.equal(accountAction({ role: "instructor", status: "pending" }), "ban");
    assert.equal(accountAction({ role: "instructor", status: "banned" }), "unban");
    assert.equal(accountAction(null), null);
});
test("percent is safe when the denominator is zero", () => {
    assert.equal(percent(0, 0), 0);
    assert.equal(percent(2, 3), 67);
});
test("dates are displayed consistently in UTC and invalid dates have a fallback", () => {
    assert.equal(formatDate("2026-12-18T23:58:00Z"), "Dec 18, 2026");
    assert.equal(formatDate(null), "—");
    assert.equal(formatDate("invalid"), "—");
});
test("error messages do not expose server internals", () => {
    assert.equal(errorMessage({ response: { status: 500, data: { message: "secret" } } }), "Something went wrong. Please try again.");
});
