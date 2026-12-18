import { useEffect, useState } from "react";
import { useDispatch, useSelector } from "react-redux";
import { Link } from "react-router-dom";
import { fetchMyCertificates } from "../store/profileSlice";
import "../style/certificates.css";

export default function MyCertificates() {
  const dispatch = useDispatch();
  const { certificates, inProgress, certificatesLoading, certificatesError } = useSelector((state) => state.profile);
  const [copied, setCopied] = useState(null);

  useEffect(() => {
    dispatch(fetchMyCertificates());
  }, [dispatch]);

  // copy the public verification link so the student can share it (LinkedIn, CV...)
  const copyLink = async (code) => {
    await navigator.clipboard.writeText(`${window.location.origin}/verify/${code}`);
    setCopied(code);
    setTimeout(() => setCopied(null), 2000);
  };

  return (
    <div className="certs-page">
      <section className="courses-header">
        <h1>My certificates</h1>
        <p>Complete all lessons and pass the final exam if your course has one.</p>
      </section>

      {certificatesLoading && <p className="state-msg">Loading certificates...</p>}
      {certificatesError && <p className="state-msg error">{certificatesError.message}</p>}

      {/* ---------- earned ---------- */}
      {!certificatesLoading && certificates.length === 0 && !certificatesError && (
        <div className="empty">
          <span>🎓</span>
          <h3>No certificates yet</h3>
          <p>Keep learning! Your certificates will appear here.</p>
          <Link to="/my-courses" className="btn btn-teal btn-sm">Go to my courses</Link>
        </div>
      )}

      <div className="certs-grid">
        {certificates.map((cert) => (
          <article key={cert.id} className="cert-card">
            {/* mini preview of the certificate */}
            <div className="cert-preview">
              <small>CERTIFICATE OF COMPLETION</small>
              <strong>{cert.course.title}</strong>
              <span className="cert-score">{cert.final_score}%</span>
            </div>

            <div className="cert-body">
              <h3>{cert.course.title}</h3>
              <p>by {cert.course.instructor} · {new Date(cert.issued_at).toLocaleDateString()}</p>
              <code className="cert-code">{cert.code}</code>

              <div className="cert-actions">
                <a href={cert.pdf_url} target="_blank" rel="noreferrer" className="btn btn-peach btn-sm">Download PDF</a>
                <button className="btn btn-outline btn-sm" onClick={() => copyLink(cert.code)}>
                  {copied === cert.code ? "Copied ✓" : "Copy verify link"}
                </button>
              </div>
            </div>
          </article>
        ))}
      </div>

      {/* ---------- still in progress ---------- */}
      {inProgress.length > 0 && (
        <section className="section">
          <div className="section-head"><h2>Almost there</h2></div>
          <ul className="progress-list">
            {inProgress.map((item) => (
              <li key={item.course_id}>
                <div>
                  <strong>{item.title}</strong>
                  <div className="progress"><div style={{ width: `${item.progress_percent}%` }} /></div>
                  <small>
                    {item.lessons_done ? "✓ Lessons done" : `${item.progress_percent}% of lessons`}
                    {" · "}
                    {!item.final_required ? "No final exam required" : item.final_passed ? "✓ Final exam passed" : "Final exam not passed yet"}
                  </small>
                </div>
                <Link to={`/courses/${item.course_id}/learn`} className="btn btn-teal btn-sm">Continue</Link>
              </li>
            ))}
          </ul>
        </section>
      )}
    </div>
  );
}