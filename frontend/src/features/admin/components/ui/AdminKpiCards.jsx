import { motion, useReducedMotion } from "motion/react";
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
    const reduced = useReducedMotion();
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
            {cards.map(({ key, label, icon: Icon, filter }, index) => {
                const share = stats ? percent(stats[key], stats.total) : null;
                return (
                    <motion.button
                        key={key}
                        type="button"
                        className="athar-kpi"
                        data-kpi={key}
                        aria-pressed={status === filter}
                        aria-label={
                            stats
                                ? `${label}: ${stats[key]}. ${key === "total" ? points.reduce((sum, day) => sum + day.count, 0) + ` ${trendLabel.toLowerCase()} in the last 30 days.` : `${share} percent of all ${population}.`} Filter ${filterLabel}`
                                : label
                        }
                        disabled={!stats}
                        onClick={() => onSelect(filter)}
                        initial={reduced ? false : { opacity: 0, y: 8 }}
                        animate={{ opacity: 1, y: 0 }}
                        transition={{
                            duration: reduced ? 0 : 0.35,
                            delay: reduced ? 0 : index * 0.035,
                        }}
                        whileHover={!reduced && stats ? { y: -3 } : undefined}
                        whileTap={!reduced && stats ? { scale: 0.985 } : undefined}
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
                                    {animate ? (
                                        <CountUp
                                            end={stats[key]}
                                            duration={1}
                                            separator=","
                                        />
                                    ) : (
                                        stats[key].toLocaleString("en-US")
                                    )}
                                </span>
                                {key === "total" ? (
                                    <>
                                        <span className="athar-kpi-caption">
                                            {trendLabel} · Last 30 days (UTC)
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
                                ) : (
                                    <>
                                        <span className="athar-kpi-caption">
                                            Share of all {population}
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
                                )}
                            </>
                        )}
                    </motion.button>
                );
            })}
        </section>
    );
}
