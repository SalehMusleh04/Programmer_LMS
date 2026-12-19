import useAdminTheme from "../../hooks/useAdminTheme";
import { motion } from "motion/react";
import CountUpModule from "react-countup";
import {
    Area,
    AreaChart,
    ResponsiveContainer,
    Tooltip,
    RadialBarChart,
    RadialBar,
    PolarAngleAxis,
} from "recharts";
import { useState, useEffect } from "react";
import { percent, formatDate } from "../../utils/userManagement";
import AdminDataState from "./AdminDataState";

const CountUp = CountUpModule.default ?? CountUpModule;
export default function AdminKpiCards({
    request, status, onSelect, retry, cards, sectionLabel, trendLabel, trend, population, filterLabel = population, radialTooltip = false,
}) {
    const { reducedMotion: reduced } = useAdminTheme();
    const [hasAnimated, setHasAnimated] = useState(false);
    const stats = request.data;
    const animate = !reduced && !hasAnimated;
    const points = stats?.[trend];
    useEffect(() => {
        if (!stats || hasAnimated) return;
        const timer = setTimeout(() => setHasAnimated(true), 1100);
        return () => clearTimeout(timer);
    }, [stats, hasAnimated]);

    if (request.error)
        return (
            <section className="athar-panel">
                <AdminDataState
                    error={request.error}
                    retry={retry}
                />
            </section>
        );

    return (
        <section
            className="athar-kpi-grid"
            data-card-count={cards.length}
            aria-label={sectionLabel}
        >
            {cards.map(({ key, label, icon: Icon, filter, format, caption, visualization, percentage, featured }, index) => {
                const mode = visualization ?? (key === "total" ? "trend" : "percentage");
                const share = stats && mode === "percentage" ? (percentage?.(stats) ?? percent(stats[key], stats.total)) : null;
                const value = stats ? (format ? format(stats[key]) : stats[key]?.toLocaleString("en-US") ?? "—") : null;
                const detail = caption ?? (mode === "trend" ? `${trendLabel} · Last 30 days (UTC)` : mode === "percentage" ? `Share of all ${population}` : "");
                const accessibleDetail = caption ?? (mode === "trend"
                    ? `${points?.reduce((sum, day) => sum + day.count, 0) ?? 0} ${trendLabel?.toLowerCase()} in the last 30 days.`
                    : mode === "percentage" ? `${share} percent of all ${population}.` : "");
                const hasAction = typeof onSelect === "function" && filter !== undefined;
                const Surface = hasAction ? motion.button : motion.div;
                return (
                    <Surface
                        key={key}
                        type={hasAction ? "button" : undefined}
                        className="athar-kpi"
                        data-kpi={key}
                        data-visualization={visualization}
                        data-featured={featured || undefined}
                        aria-pressed={hasAction ? status === filter : undefined}
                        aria-label={
                            stats
                                ? `${label}: ${value}. ${accessibleDetail}${hasAction ? ` Filter ${filterLabel}` : ""}`
                                : label
                        }
                        disabled={hasAction ? !stats : undefined}
                        onClick={hasAction ? () => onSelect(filter) : undefined}
                        initial={reduced ? false : { opacity: 0, y: 8 }}
                        animate={{ opacity: 1, y: 0 }}
                        transition={{
                            duration: reduced ? 0 : 0.35,
                            delay: reduced ? 0 : index * 0.035,
                        }}
                        whileHover={hasAction && !reduced && stats ? { y: -3 } : undefined}
                        whileTap={hasAction && !reduced && stats ? { scale: 0.985 } : undefined}
                    >
                        <span className="athar-kpi-head">
                            <span>{label}</span>
                            <span className="athar-kpi-icon">
                                <Icon
                                    size={19}
                                    aria-hidden="true"
                                />
                            </span>
                        </span>
                        {!stats ? (
                            <span
                                className="athar-skeleton athar-kpi-placeholder"
                                aria-label="Loading statistics"
                            />
                        ) : (
                            <>
                                <span className="athar-kpi-number">
                                    {animate && !format && typeof stats[key] === "number" ? (
                                        <CountUp
                                            end={stats[key]}
                                            duration={1}
                                            separator=","
                                        />
                                    ) : (
                                        value
                                    )}
                                </span>
                                {mode === "trend" ? (
                                    <>
                                        <span className="athar-kpi-caption">
                                            {detail}
                                        </span>
                                        <span
                                            className="athar-sparkline"
                                            aria-hidden="true"
                                        >
                                            <ResponsiveContainer
                                                width="100%"
                                                height={52}
                                            >
                                                <AreaChart
                                                    accessibilityLayer={false}
                                                    data={points}
                                                    margin={{
                                                        top: 4,
                                                        right: 2,
                                                        bottom: 0,
                                                        left: 2,
                                                    }}
                                                >
                                                    <Area
                                                        type="monotone"
                                                        dataKey="count"
                                                        stroke="currentColor"
                                                        fill="currentColor"
                                                        fillOpacity={0.1}
                                                        strokeWidth={2}
                                                        isAnimationActive={animate}
                                                        animationDuration={800}
                                                    />
                                                    <Tooltip
                                                        formatter={(value) => [
                                                            value,
                                                            trendLabel,
                                                        ]}
                                                        labelFormatter={(index) =>
                                                            formatDate(
                                                                points[index]?.date,
                                                            )
                                                        }
                                                    />
                                                </AreaChart>
                                            </ResponsiveContainer>
                                        </span>
                                    </>
                                ) : mode === "percentage" ? (
                                    <>
                                        <span className="athar-kpi-caption">
                                            {detail}
                                        </span>
                                        <span
                                            className="athar-radial"
                                            aria-hidden="true"
                                        >
                                            <RadialBarChart
                                                accessibilityLayer={false}
                                                width={86}
                                                height={64}
                                                cx={43}
                                                cy={32}
                                                innerRadius={20}
                                                outerRadius={30}
                                                startAngle={90}
                                                endAngle={-270}
                                                data={[{ value: share }]}
                                            >
                                                <PolarAngleAxis
                                                    type="number"
                                                    domain={[0, 100]}
                                                    tick={false}
                                                />
                                                {radialTooltip && <Tooltip
                                                    formatter={(value) => [`${value}%`, label]}
                                                />}
                                                <RadialBar
                                                    dataKey="value"
                                                    background={{
                                                        fill: "var(--athar-chart-track)",
                                                    }}
                                                    fill="var(--athar-kpi-color)"
                                                    cornerRadius={20}
                                                    isAnimationActive={animate}
                                                    animationDuration={800}
                                                />
                                            </RadialBarChart>
                                            <span>{share}%</span>
                                        </span>
                                    </>
                                ) : detail && <span className="athar-kpi-caption">{detail}</span>}
                            </>
                        )}
                    </Surface>
                );
            })}
        </section>
    );
}
