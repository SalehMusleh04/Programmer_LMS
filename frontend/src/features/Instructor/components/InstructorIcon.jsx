const paths = {
  overview: "M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z",
  book: "M12 5Q8 2 2 4v15q6-2 10 1 4-3 10-1V4Q16 2 12 5v15",
  quiz: "M9 5H6a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-3M9 3h6v4H9z M8 14l3 3 5-6",
  logout: "M10 4H4v16h6 M9 12h12m-4-4 4 4-4 4",
  plus: "M5 12h14M12 5v14",
  minus: "M5 12h14",
  back: "M20 12H4m7-7-7 7 7 7",
  edit: "M4 16 16 4l4 4L8 20H4z M14 6l4 4",
  trash: "M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7",
  clock: "M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0M12 7v5l3 2",
  list: "M9 6h12M9 12h12M9 18h12M3 6h1M3 12h1M3 18h1",
  calendar: "M3 5h18v16H3zM7 3v4M17 3v4M3 10h18",
  sliders: "M3 6h7m4 0h7M3 18h12m4 0h2M3 12h3m4 0h11M10 4h4v4h-4zM6 10h4v4H6zM15 16h4v4h-4z",
};

export default function InstructorIcon({ name, size = 18 }) {
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor"
      strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d={paths[name]} />
    </svg>
  );
}
