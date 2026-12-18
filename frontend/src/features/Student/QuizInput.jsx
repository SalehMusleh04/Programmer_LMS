import { useEffect, useRef, useState } from "react";
import { ArrowDown, ArrowUp, GripVertical } from "lucide-react";
import { isProgram } from "./useQuizAnswers";

function CodeInput({ value, language, onChange }) {
  const host = useRef(null);
  const instance = useRef(null);
  const latest = useRef({ value, onChange });
  const [mode, setMode] = useState("loading");
  useEffect(() => {
    latest.current = { value, onChange };
    if (instance.current && instance.current.getValue() !== value) instance.current.setValue(value);
  }, [value, onChange]);
  useEffect(() => {
    let disposed = false;
    import("./quizEditor").then(({ createEditor }) => {
      if (disposed) return;
      instance.current = createEditor(host.current, language, latest.current.value, code => {
        if (code !== latest.current.value) latest.current.onChange(code);
      });
      setMode("ready");
    }).catch(() => { if (!disposed) setMode("plain"); });
    return () => {
      disposed = true;
      instance.current?.dispose();
      instance.current = null;
    };
  }, [language]);

  return <div className="sq-program">
    <strong>Your code · {language || "Plain text"}</strong>
    {mode === "loading" && <p role="status">Loading editor…</p>}
    {mode === "plain" ? <textarea aria-label="Your code" dir="ltr" rows={13}
      value={value} spellCheck={false} onChange={e => onChange(e.target.value)} />
      : <div ref={host} className="sq-editor" dir="ltr" />}
    <small>Submit your full solution. Code won’t run in this editor.</small>
  </div>;
}

function Blocks({ options, value, onChange }) {
  const drag = useRef(null);
  const order = value ?? options.map((_, i) => i);
  const [message, setMessage] = useState("");
  function move(from, to) {
    if (from == null || from === to || to < 0 || to >= order.length) return;
    const next = [...order];
    next.splice(to, 0, ...next.splice(from, 1));
    onChange(next);
    setMessage("Block moved from position " + (from + 1) + " to " + (to + 1));
  }
  return <>
    <p>Drag blocks or use the arrows to put the code in order.</p>
    <ol className="sq-options sq-blocks" aria-label="Code blocks">
      {order.map((id, i) => <li key={id} draggable
        onDragStart={e => { drag.current = i; e.dataTransfer.setData("text/plain", String(id)); }}
        onDragEnd={() => { drag.current = null; }} onDragOver={e => e.preventDefault()}
        onDrop={e => { e.preventDefault(); move(drag.current, i); drag.current = null; }}>
        <GripVertical size={18} aria-hidden="true" />
        <pre dir="ltr" tabIndex={0}><code>{options[id]}</code></pre>
        {[-1, 1].map(delta => <button key={delta} type="button"
          aria-label={"Move block " + (i + 1) + (delta === 1 ? " down" : " up")}
          aria-disabled={i + delta < 0 || i + delta >= order.length}
          onClick={() => move(i, i + delta)}>
          {delta === 1 ? <ArrowDown size={17} /> : <ArrowUp size={17} />}
        </button>)}
      </li>)}
    </ol>
    <span role="status" className="sq-sr">{message}</span>
    {!value && <button className="btn btn-outline" onClick={() => onChange(order)}>Use this order</button>}
  </>;
}

export default function QuizInput({ item, value, language, onChange }) {
  if (isProgram(item.type)) return <CodeInput language={language} value={value ?? item.starter_code ?? ""} onChange={onChange} />;
  if (item.type === "arrange_blocks") return <Blocks options={item.options} value={value} onChange={onChange} />;
  if (item.type === "mcq" || item.type === "true_false") {
    const binary = item.type === "true_false";
    return <fieldset className="sq-options">
      <legend className="sq-sr">Select one answer</legend>
      {(binary ? ["True", "False"] : item.options).map((option, i) => {
        const answer = binary ? i === 0 : i;
        return <label key={i} data-selected={value === answer}>
          <input type="radio" name={"choice-" + item.id} checked={value === answer} onChange={() => onChange(answer)} />
          <span dir="auto">{option}</span>
        </label>;
      })}
    </fieldset>;
  }
  const fill = item.type === "fill_code";
  return <label className="sq-text">
    {fill ? "Enter only the missing code (___)" : "Enter the exact output, including line breaks"}
    <textarea dir="ltr" spellCheck={false} value={value ?? ""} rows={fill ? 3 : 5}
      onChange={e => onChange(e.target.value)} />
  </label>;
}
