import { useEffect, useState } from "react";

export default function CourseThumbnail({
  src,
  title,
  className = "",
  placeholderClassName = "",
}) {
  const [failed, setFailed] = useState(false);
  useEffect(() => setFailed(false), [src]);

  if (!src || failed) {
    return (
      <div className={`course-image-placeholder ${placeholderClassName}`}>
        {title?.trim()?.[0]?.toUpperCase() || "C"}
      </div>
    );
  }

  return (
    <img
      className={className}
      src={src}
      alt={`${title || "Course"} thumbnail`}
      loading="lazy"
      onError={() => setFailed(true)}
    />
  );
}
