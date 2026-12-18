import test from "node:test";
import assert from "node:assert/strict";
import { APPLICATION_FILTERS, applicationParams, canReview, cvObjectUrl, professionalUrl, rejectionError, validatePdf } from "../../src/features/admin/utils/instructorApplications.js";

test("application requests use the actual query keys and omit empty values", () => {
    assert.deepEqual(applicationParams(APPLICATION_FILTERS), { page: 1, per_page: 15 });
    const params = applicationParams({
        ...APPLICATION_FILTERS, search: "  alice@example.com  ", status: "pending",
        specialization: " Web ", submitted_from: "2026-12-01", submitted_to: "2026-12-18", page: 2, role: "admin",
    });
    assert.deepEqual(params, {
        search: "alice@example.com", status: "pending", specialization: "Web",
        submitted_from: "2026-12-01", submitted_to: "2026-12-18", page: 2, per_page: 15,
    });
});

test("pending instructor applications remain reviewable without lifting a ban", () => {
    const admin = { role: "admin", status: "active" };
    const application = { status: "pending", user: { role: "instructor", status: "banned" } };
    assert.equal(canReview(application, admin), true);
    assert.equal(canReview({ ...application, status: "approved" }, admin), false);
    assert.equal(canReview({ ...application, status: "rejected" }, admin), false);
    assert.equal(canReview({ ...application, user: { role: "student" } }, admin), false);
    assert.equal(canReview(application, { ...admin, status: "banned" }), false);
});

test("rejection reasons must be nonblank and within the backend limit", () => {
    assert.match(rejectionError(" \n\t "), /required/);
    assert.match(rejectionError("😀".repeat(2001)), /2000/);
    assert.equal(rejectionError(" " + "😀".repeat(2000) + " "), "");
});

test("CV preview requires the response MIME type and PDF signature", async () => {
    const pdf = new Blob(["%PDF-1.7"], { type: "application/pdf" });
    assert.equal(await validatePdf(pdf, "application/pdf"), pdf);
    await assert.rejects(validatePdf(pdf, "text/html"));
    await assert.rejects(validatePdf(new Blob(["<html>"]), "application/pdf"));
});

test("CV object URLs are revoked with the owning request and never created after cancellation", () => {
    const controller = new AbortController();
    const calls = [];
    const browserUrl = {
        createObjectURL(blob) { calls.push(blob); return "blob:cv"; },
        revokeObjectURL(url) { calls.push(url); },
    };
    const pdf = new Blob(["%PDF-"]);
    assert.equal(cvObjectUrl(pdf, controller.signal, browserUrl), "blob:cv");
    controller.abort();
    assert.throws(() => cvObjectUrl(pdf, controller.signal, browserUrl), { name: "AbortError" });
    assert.deepEqual(calls, [pdf, "blob:cv"]);
});

test("professional links only accept absolute HTTP or HTTPS URLs", () => {
    assert.equal(professionalUrl("https://example.com/work"), "https://example.com/work");
    assert.equal(professionalUrl("javascript:alert(1)"), null);
    assert.equal(professionalUrl("/relative"), null);
});
