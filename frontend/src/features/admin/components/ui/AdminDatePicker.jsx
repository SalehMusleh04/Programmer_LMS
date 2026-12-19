import { useRef, useState } from "react";
import { Popover } from "radix-ui";
import { CalendarDays, ChevronLeft, ChevronRight } from "lucide-react";
import useAdminPortal from "../../hooks/useAdminPortal";

const monthFormat = new Intl.DateTimeFormat("en-US", {
    month: "long",
    year: "numeric",
    timeZone: "UTC",
});
const dateFormat = new Intl.DateTimeFormat("en-US", {
    month: "short",
    day: "numeric",
    year: "numeric",
    timeZone: "UTC",
});
const fullDateFormat = new Intl.DateTimeFormat("en-US", { dateStyle: "full", timeZone: "UTC" });
const weekdays = ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"];

function dateKey(date) {
    return date.toISOString().slice(0, 10);
}

function parseDate(value) {
    return new Date(value + "T00:00:00Z");
}

function shiftDays(date, amount) {
    const next = new Date(date);
    next.setUTCDate(next.getUTCDate() + amount);
    return next;
}

function firstOfMonth(date) {
    const next = new Date(date);
    next.setUTCDate(1);
    return next;
}
function shiftMonths(date, amount) {
    const next = firstOfMonth(date);
    next.setUTCMonth(next.getUTCMonth() + amount);
    const last = new Date(next);
    last.setUTCMonth(last.getUTCMonth() + 1, 0);
    next.setUTCDate(Math.min(date.getUTCDate(), last.getUTCDate()));
    return next;
}

export default function AdminDatePicker({ label, value, onChange, invalid = false, describedBy }) {
    const container = useAdminPortal();
    const [open, setOpen] = useState(false);
    const [today, setToday] = useState(() => dateKey(new Date()));
    const [focused, setFocused] = useState(() =>
        value ? parseDate(value) : parseDate(dateKey(new Date())),
    );
    const [month, setMonth] = useState(() => firstOfMonth(focused));
    const calendarRef = useRef(null);
    const focusTarget = useRef(null);
    const start = shiftDays(month, -month.getUTCDay());
    const days = Array.from({ length: 42 }, (_, index) => shiftDays(start, index));

    function handleOpen(next) {
        if (next) {
            const current = dateKey(new Date());
            setToday(current);
            const initial = parseDate(value || current);
            setFocused(initial);
            setMonth(firstOfMonth(initial));
        }
        setOpen(next);
    }
    function goTo(date, moveFocus = false) {
        if (date.getUTCFullYear() < 1 || date.getUTCFullYear() > 9999) return;
        const key = dateKey(date);
        setFocused(date);
        setMonth(firstOfMonth(date));
        if (moveFocus) {
            focusTarget.current = key;
            requestAnimationFrame(() => {
                if (focusTarget.current === key) {
                    calendarRef.current?.querySelector('[data-date="' + key + '"]')?.focus();
                }
            });
        }
    }

    function selectDate(key) {
        onChange(key);
        setOpen(false);
    }

    function handleKey(event, date) {
        let next;
        switch (event.key) {
            case "ArrowLeft":
                next = shiftDays(date, -1);
                break;
            case "ArrowRight":
                next = shiftDays(date, 1);
                break;
            case "ArrowUp":
                next = shiftDays(date, -7);
                break;
            case "ArrowDown":
                next = shiftDays(date, 7);
                break;
            case "Home":
                next = shiftDays(date, -date.getUTCDay());
                break;
            case "End":
                next = shiftDays(date, 6 - date.getUTCDay());
                break;
            case "PageUp":
                next = shiftMonths(date, event.shiftKey ? -12 : -1);
                break;
            case "PageDown":
                next = shiftMonths(date, event.shiftKey ? 12 : 1);
                break;
            default:
                return;
        }
        event.preventDefault();
        goTo(next, true);
    }
    return (
        <Popover.Root
            open={open}
            onOpenChange={handleOpen}
        >
            <Popover.Trigger asChild>
                <button
                    type="button"
                    className="athar-field-trigger athar-date-trigger"
                    aria-label={
                        label + ": " + (value ? dateFormat.format(parseDate(value)) : "Choose date")
                    }
                    aria-invalid={invalid || undefined}
                    aria-describedby={describedBy}
                >
                    <CalendarDays
                        size={16}
                        aria-hidden="true"
                    />
                    <span>{value ? dateFormat.format(parseDate(value)) : "Select date"}</span>
                </button>
            </Popover.Trigger>
            <Popover.Portal container={container}>
                <Popover.Content
                    className="athar-calendar"
                    align="start"
                    sideOffset={6}
                    collisionPadding={12}
                    aria-label={label + " calendar"}
                    onOpenAutoFocus={(event) => {
                        event.preventDefault();
                        calendarRef.current?.querySelector('[tabindex="0"]')?.focus();
                    }}
                >
                    <div className="athar-calendar-header">
                        <button
                            type="button"
                            className="athar-calendar-nav"
                            aria-label="Previous month"
                            disabled={month.getUTCFullYear() === 1 && month.getUTCMonth() === 0}
                            onClick={() => goTo(shiftMonths(focused, -1))}
                        >
                            <ChevronLeft size={18} />
                        </button>
                        <strong aria-live="polite">{monthFormat.format(month)}</strong>
                        <button
                            type="button"
                            className="athar-calendar-nav"
                            aria-label="Next month"
                            disabled={month.getUTCFullYear() === 9999 && month.getUTCMonth() === 11}
                            onClick={() => goTo(shiftMonths(focused, 1))}
                        >
                            <ChevronRight size={18} />
                        </button>
                    </div>
                    <div
                        role="grid"
                        aria-label={monthFormat.format(month)}
                        ref={calendarRef}
                    >
                        <div
                            className="athar-calendar-week"
                            role="row"
                        >
                            {weekdays.map((day) => (
                                <span
                                    key={day}
                                    role="columnheader"
                                >
                                    {day}
                                </span>
                            ))}
                        </div>
                        {Array.from({ length: 6 }, (_, week) => (
                            <div
                                role="row"
                                className="athar-calendar-week"
                                key={week}
                            >
                                {days.slice(week * 7, week * 7 + 7).map((day) => {
                                    const key = dateKey(day);
                                    const available =
                                        day.getUTCFullYear() >= 1 && day.getUTCFullYear() <= 9999;
                                    return (
                                        <div
                                            key={key}
                                            role="gridcell"
                                            aria-selected={key === value}
                                        >
                                            <button
                                                type="button"
                                                className="athar-calendar-day"
                                                data-date={key}
                                                data-outside={
                                                    day.getUTCMonth() !== month.getUTCMonth()
                                                }
                                                data-selected={key === value}
                                                aria-current={key === today ? "date" : undefined}
                                                aria-label={fullDateFormat.format(day)}
                                                disabled={!available}
                                                tabIndex={key === dateKey(focused) ? 0 : -1}
                                                onKeyDown={(event) => handleKey(event, day)}
                                                onClick={() => selectDate(key)}
                                            >
                                                {day.getUTCDate()}
                                            </button>
                                        </div>
                                    );
                                })}
                            </div>
                        ))}
                    </div>
                    <div className="athar-calendar-footer">
                        <button
                            type="button"
                            onClick={() => selectDate("")}
                            disabled={!value}
                        >
                            Clear
                        </button>
                        <button
                            type="button"
                            onClick={() => selectDate(today)}
                        >
                            Today
                        </button>
                    </div>
                </Popover.Content>
            </Popover.Portal>
        </Popover.Root>
    );
}
