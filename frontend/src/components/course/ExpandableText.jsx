import { useEffect, useId, useRef, useState } from "react";
import { Link } from "react-router-dom";
import "../../style/expandable-text.css";

export default function ExpandableText({ text, to, className = "", as: Tag = "div" }) {
  const [expandedText, setExpandedText] = useState(null);
  const [truncated, setTruncated] = useState(false);
  const textRef = useRef(null);
  const id = useId();
  const expanded = text != null && expandedText === text;

  useEffect(() => {
    const element = textRef.current;
    if (!element || expanded) return;
    let active = true;
    const measure = () => { if (active) setTruncated(element.scrollHeight > element.clientHeight + 1); };
    measure();
    const observer = new ResizeObserver(measure);
    observer.observe(element);
    document.fonts?.ready.then(measure);
    return () => { active = false; observer.disconnect(); };
  }, [text, expanded]);

  const contentClass = `expandable-text-content${expanded ? " is-expanded" : ""}`;

  return <div className={`expandable-text ${className}`}>
    {to ? <Link id={id} ref={textRef} className={contentClass} to={to}>{text}</Link> : <Tag id={id} ref={textRef} className={contentClass}>{text}</Tag>}
    {(truncated || expanded) && <button type="button" className="expandable-text-toggle" aria-expanded={expanded} aria-controls={id} onClick={() => setExpandedText(expanded ? null : text)}>{expanded ? "See less" : "See more"}</button>}
  </div>;
}
