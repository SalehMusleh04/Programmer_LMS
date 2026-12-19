import useAdminTheme from "../hooks/useAdminTheme";
import { useState } from "react";

import { Cell, Pie, PieChart, ResponsiveContainer, Tooltip } from "recharts";

export default function AdminReportDonut({ items, total, totalLabel = "Total", selected, onSelect, rounded = false }) {
    const { reducedMotion: reduced } = useAdminTheme();
    const [active, setActive] = useState("");
    const chartItems = items.filter((item) => item.count > 0);
    const percent = (count) => total ? Math.round(1000 * count / total) / 10 : 0;
    const toggle = (key) => onSelect ? onSelect(key === selected ? "" : key) : setActive(active === key ? "" : key);
    return <>
        <div className="athar-report-donut">
            <ResponsiveContainer width="100%" height="100%">
                <PieChart>
                    <Pie data={chartItems.length ? chartItems : [{ key: "none", label: "No data", count: 1, color: "var(--athar-chart-track)" }]}
                        dataKey="count" nameKey="label" innerRadius="63%" outerRadius="88%"
                        stroke={chartItems.length > 1 ? "var(--adm-surface)" : "none"} strokeWidth={2} cornerRadius={rounded ? 5 : 0}
                        isAnimationActive={!reduced} onClick={(_, index) => chartItems[index] && toggle(chartItems[index].key)}>
                        {(chartItems.length ? chartItems : [{ key: "none", color: "var(--athar-chart-track)" }]).map(({ key, color }) =>
                            <Cell key={key} fill={color} opacity={(selected || active) && key !== (selected || active) ? .45 : 1} />)}
                    </Pie>
                    {total > 0 && <Tooltip formatter={(count) => `${count} (${percent(count)}%)`} />}
                </PieChart>
            </ResponsiveContainer>
            <div className="athar-donut-total"><strong>{total.toLocaleString("en-US")}</strong><small>{totalLabel}</small></div>
        </div>
        <div className="athar-report-legend">
            {items.map(({ key, label, count, color }) => <button type="button" key={key} aria-pressed={(selected || active) === key}
                onClick={() => toggle(key)}>
                <i style={{ background: color }} aria-hidden="true" /><span>{label}</span>
                <strong>{count} <small>({percent(count)}%)</small></strong>
            </button>)}
        </div>
    </>;
}
