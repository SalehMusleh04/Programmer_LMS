// Shows 5 stars filled according to the rating (e.g. 4.3 -> 4 full stars)
export default function StarRating({ value = 0, size = 14 }) {
  const full = Math.round(value);
  return (
    <span className="stars" style={{ fontSize: size }}>
      {[1, 2, 3, 4, 5].map((n) => (
        <span key={n} className={n <= full ? "star on" : "star"}>★</span>
      ))}
    </span>
  );
}