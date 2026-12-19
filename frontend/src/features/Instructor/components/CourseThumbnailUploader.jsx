import { useEffect, useState } from "react";

export default function CourseThumbnailUploader({ value, onChange, error }) {
  const [previewFailed, setPreviewFailed] = useState(false);
  useEffect(() => setPreviewFailed(false), [value]);
  const choose = (event) => {
    const file = event.target.files?.[0];
    if (!file) return;
    event.target.value = "";
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 3 * 1024 * 1024) { onChange(null, 'Choose a JPG, PNG, or WebP image up to 3 MB.'); return; }
    onChange(file, '');
  };
  return <div className="thumbnail-uploader"><label>Course thumbnail<input type="file" accept="image/jpeg,image/png,image/webp" onChange={choose} /></label>{value && !previewFailed ? <img className="thumbnail-preview" src={value} alt="Course thumbnail preview" onError={() => setPreviewFailed(true)} /> : <div className="thumbnail-placeholder">{value ? "Thumbnail preview unavailable" : "No thumbnail uploaded yet"}</div>}{error && <small className="field-error">{error}</small>}<small className="form-help">JPG, PNG or WebP. Maximum 3 MB. Select an image, then save the course to upload it.</small></div>;
}
