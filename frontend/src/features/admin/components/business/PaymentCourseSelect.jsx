import { useCallback, useRef, useState } from "react";
import { Popover } from "radix-ui";
import { Check, ChevronDown, Search } from "lucide-react";
import useAdminPortal from "../../hooks/useAdminPortal";
import useAdminRequest from "../../hooks/useAdminRequest";
import { paymentCourses } from "../../services/paymentsApi";
import AdminDataState from "../ui/AdminDataState";
import { Input } from "../ui/Input";

export default function PaymentCourseSelect({ value, onChange, loadOptions = paymentCourses, label = "Course", allLabel = "All courses", emptyLabel = "No courses have payments" }) {
    const container = useAdminPortal();
    const [open, setOpen] = useState(false);
    const [search, setSearch] = useState("");
    const [attempt, setAttempt] = useState(0);
    const [selection, setSelection] = useState(null);
    const input = useRef(null);
    const list = useRef(null);
    // The attempt changes the loader identity after an error.
    // eslint-disable-next-line react-hooks/exhaustive-deps
    const loader = useCallback((signal) => loadOptions(search, value, signal), [search, value, attempt, loadOptions]);
    const request = useAdminRequest(loader, open || Boolean(value));
    const selected = request.data?.find((course) => String(course.id) === String(value));
    const title = value ? selected?.title ?? (String(selection?.id) === String(value) ? selection.title : label + " #" + value) : allLabel;
    const options = request.data ?? [];

    function move(event) {
        const items = [...(list.current?.querySelectorAll('[role="option"]') ?? [])];
        if (!items.length) return;
        const current = items.indexOf(document.activeElement);
        if (event.key === "ArrowDown") items[(current + 1) % items.length]?.focus();
        else if (event.key === "ArrowUp") {
            if (current <= 0) input.current?.focus();
            else items[current - 1]?.focus();
        } else if (current >= 0 && event.key === "Home") items[0]?.focus();
        else if (current >= 0 && event.key === "End") items.at(-1)?.focus();
        else return;
        event.preventDefault();
    }

    function choose(course) {
        setSelection(course);
        onChange(course ? String(course.id) : "");
        setOpen(false);
        setSearch("");
    }

    return <div className="athar-filter-field">
        <span>{label}</span>
        <Popover.Root open={open} onOpenChange={(next) => { setOpen(next); if (!next) setSearch(""); }}>
            <Popover.Trigger className="athar-field-trigger athar-course-trigger" aria-label={label + ": " + title}>
                <span>{title}</span><ChevronDown size={16} aria-hidden="true" />
            </Popover.Trigger>
            <Popover.Portal container={container}>
                <Popover.Content className="athar-select-content athar-course-options" align="start" sideOffset={6}
                    aria-label={"Choose " + label.toLowerCase()} onKeyDown={move} onOpenAutoFocus={(event) => { event.preventDefault(); input.current?.focus(); }}>
                    <div className="athar-course-search"><Search size={16} aria-hidden="true" />
                        <Input ref={input} aria-label={"Search " + label.toLowerCase() + " options"} placeholder="Search options…" value={search}
                            onChange={(event) => setSearch(event.target.value)} maxLength={120} /></div>
                    <AdminDataState {...request} retry={() => setAttempt((current) => current + 1)} loadingLabel="Loading options" />
                    <div role="listbox" aria-label={label + " options"} ref={list} className="athar-course-option-list">
                        {!search.trim() && <button className="athar-select-option" type="button" role="option" aria-selected={!value} onClick={() => choose(null)}>
                            {allLabel} {!value && <Check size={16} aria-hidden="true" />}
                        </button>}
                        {options.map((course) => <button className="athar-select-option" type="button" role="option" key={course.id}
                            aria-selected={String(course.id) === String(value)} onClick={() => choose(course)}>
                            {course.title} {String(course.id) === String(value) && <Check size={16} aria-hidden="true" />}
                        </button>)}
                    </div>
                    {!request.loading && !request.error && !options.length && <p role="status">{search ? "No matching options" : emptyLabel}</p>}
                </Popover.Content>
            </Popover.Portal>
        </Popover.Root>
    </div>;
}
