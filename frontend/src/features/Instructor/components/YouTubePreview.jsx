export function youtubeId(value) {
  try {
    const url = new URL(value);
    const host = url.hostname.replace(/^www\./, "");
    const id =
      host === "youtu.be"
        ? url.pathname.slice(1)
        : url.searchParams.get("v") ||
          url.pathname.match(/\/(?:embed|shorts)\/([^/?]+)/)?.[1];
    return id && /^[A-Za-z0-9_-]{11}$/.test(id) ? id : "";
  } catch {
    return "";
  }
}
export default function YouTubePreview({ url }) {
  const id = youtubeId(url);
  return id ? (
    <div className="youtube-preview">
      <iframe
        title="YouTube lesson preview"
        src={`https://www.youtube-nocookie.com/embed/${id}`}
        allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
        allowFullScreen
      />
    </div>
  ) : (
    <p className="form-help">
      Enter a valid YouTube URL to preview the lesson.
    </p>
  );
}
