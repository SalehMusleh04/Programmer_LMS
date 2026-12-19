import { useEffect, useState } from "react";
import logo from "../features/admin/assets/branding/athar-logo-white.svg";
import "../style/splash.css";

export default function SplashScreen({ children }) {
  const [phase, setPhase] = useState(() => window.location.pathname === "/" ? "visible" : "finished");

  useEffect(() => {
    if (window.location.pathname !== "/") return;
    const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    const exit = window.setTimeout(() => setPhase("leaving"), reducedMotion ? 300 : 1700);
    const finish = window.setTimeout(() => setPhase("finished"), reducedMotion ? 300 : 2250);
    return () => { window.clearTimeout(exit); window.clearTimeout(finish); };
  }, []);

  const active = phase !== "finished";

  return <>
    <div inert={active ? true : undefined}>{children}</div>
    {active && <div className={`splash-screen ${phase === "leaving" ? "splash-screen-leaving" : ""}`} role="status" aria-label="Loading Athar">
      <div className="splash-orbit splash-orbit-one" aria-hidden="true" />
      <div className="splash-orbit splash-orbit-two" aria-hidden="true" />
      <div className="splash-content">
        <img src={logo} alt="" className="splash-logo" />
        <div className="splash-wordmark">ATHAR<span>.</span></div>
        <p>LEARN. BUILD. GROW.</p>
        <div className="splash-progress" aria-hidden="true"><span /></div>
      </div>
    </div>}
  </>;
}
