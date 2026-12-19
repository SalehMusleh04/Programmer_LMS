import { motion, useReducedMotion } from "motion/react";

export default function AdminPageHeader({ title, description, headingId, children }) {
    const reduced = useReducedMotion();
    return <motion.header className="athar-panel athar-users-header"
        initial={reduced ? false : { opacity: 0, y: 8 }}
        animate={{ opacity: 1, y: 0 }} transition={{ duration: reduced ? 0 : .4 }}>
        <div><h1 id={headingId} tabIndex={-1}>{title}</h1><p>{description}</p></div>
        {children}
    </motion.header>;
}
