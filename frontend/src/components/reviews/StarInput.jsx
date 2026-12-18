import { useState } from "react";

// clickable stars for the review form
export default function StarInput({ value, onChange }) {
  const [hover, setHover] = useState(0);
  const labels = ["", "Bad", "Not good", "Okay", "Good", "Excellent"];
  const shown = hover || value;

  return (
    <div className="star-input" onMouseLeave={() => setHover(0)}>
      {[1, 2, 3, 4, 5].map((n) => (
        <button
          key={n}
          type="button"
          className={n <= shown ? "on" : ""}
          onMouseEnter={() => setHover(n)}
          onClick={() => onChange(n)}
          aria-label={`${n} stars`}
        >
          ★
        </button>
      ))}
      <span>{labels[shown]}</span>
    </div>
  );
}