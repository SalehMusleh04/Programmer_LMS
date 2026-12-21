import { useEffect, useRef } from "react";
import { Outlet } from "react-router-dom";
import Navbar from "./Navbar";
import Footer from "./Footer";
import { AdminThemeProvider } from "../../features/admin/context/AdminThemeProvider";
import "../../features/admin/styles/tailwind.css";
import "../../features/admin/styles/admin.css";
import "../../style/theme.css";
import "../../style/coursiva.css";
import "../../style/athar-prototype.css";
import "../../style/design-system.css";
import "../../style/refined.css";
import "../../style/cinematic.css";
import "../../style/theme-corrections.css";

// Every public / student page is rendered inside this layout (navbar + footer)
export default function MainLayout() {
  const mainRef = useRef(null);

  useEffect(() => {
    const main = mainRef.current;
    if (!main || !("IntersectionObserver" in window)) return;

    const selector = ".studio-section-heading, .studio-category, .studio-discover, .studio-values, .studio-teach, .course-card, .browse-card, .my-learning-resume, .my-learning-course, .about-intro, .about-features article, .prototype-detail-section";
    const seen = new WeakSet();
    const observer = new IntersectionObserver((entries) => {
      entries.forEach(({ target, isIntersecting }) => {
        if (!isIntersecting) return;
        target.classList.add("scroll-reveal-visible");
        observer.unobserve(target);
      });
    }, { threshold: 0.08, rootMargin: "0px 0px -24px 0px" });

    const observeNewElements = () => {
      main.querySelectorAll(selector).forEach((element) => {
        if (seen.has(element)) return;
        seen.add(element);
        if (element.getBoundingClientRect().top < window.innerHeight) return;
        element.classList.add("scroll-reveal");
        observer.observe(element);
      });
    };

    observeNewElements();
    const mutations = new MutationObserver(observeNewElements);
    mutations.observe(main, { childList: true, subtree: true });
    return () => { mutations.disconnect(); observer.disconnect(); };
  }, []);

  return (
    <AdminThemeProvider><div className="site">
      <Navbar />
      <main className="site-main" ref={mainRef}>
        <Outlet />
      </main>
      <Footer />
    </div></AdminThemeProvider>
  );
}
