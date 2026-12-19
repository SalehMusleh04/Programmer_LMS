import { motion } from "motion/react";
import useAdminTheme from "../../hooks/useAdminTheme";

export default function AdminPageHeader({ title, description, headingId, summary, children }) {
    const { reducedMotion: reduced } = useAdminTheme();
    return <motion.header className="athar-panel athar-users-header"
        initial={reduced ? false : { opacity: 0, y: 8 }}
        animate={{ opacity: 1, y: 0 }} transition={{ duration: reduced ? 0 : .4 }}>
        <div>{summary ? <div className="athar-page-heading"><h1 id={headingId} tabIndex={-1}>{title}</h1>{summary}</div> : <h1 id={headingId} tabIndex={-1}>{title}</h1>}{description && <p>{description}</p>}</div>
        {children}
    </motion.header>;
}
