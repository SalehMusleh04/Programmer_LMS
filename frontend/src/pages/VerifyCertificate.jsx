import { useEffect, useState } from "react";
import { useDispatch, useSelector } from "react-redux";
import { useNavigate, useParams } from "react-router-dom";
import { verifyCertificate } from "../store/profileSlice";
import "../style/certificates.css";

// public page: /verify  (search box)  and  /verify/:code  (result)
export default function VerifyCertificate() {
  const { code } = useParams();
  const navigate = useNavigate();
  const dispatch = useDispatch();
  const { verified, verifyLoading, verifyError } = useSelector((state) => state.profile);
  const [input, setInput] = useState(code ?? "");

  useEffect(() => {
    if (code) dispatch(verifyCertificate(code));
  }, [code, dispatch]);

  const handleSubmit = (e) => {
    e.preventDefault();
    const value = input.trim().toUpperCase();
    if (value) navigate(`/verify/${value}`);
  };

  return (
    <div className="verify-page">
      <section className="courses-header">
        <h1>Verify a certificate</h1>
        <p>Enter the certificate ID printed at the bottom of the certificate.</p>
        <form className="hero-search" onSubmit={handleSubmit}>
          <input value={input} onChange={(e) => setInput(e.target.value)} placeholder="CERT-2026-XXXXXXXX" />
          <button type="submit" className="btn btn-teal btn-sm">Verify</button>
        </form>
      </section>

      {code && (
        <div className="pay-page">
          <div className="pay-card">
            {verifyLoading && (
              <>
                <div className="pay-icon loading"><span className="spinner" /></div>
                <h1>Checking...</h1>
              </>
            )}

            {verified?.valid && (
              <>
                <div className="pay-icon success">✓</div>
                <h1>Valid certificate</h1>
                <p>This certificate was issued by Programmer.</p>
                <div className="receipt">
                  <div><span>Student</span><strong>{verified.student}</strong></div>
                  <div><span>Course</span><strong>{verified.course.title}</strong></div>
                  <div><span>Instructor</span><strong>{verified.course.instructor}</strong></div>
                  <div><span>Final score</span><strong>{verified.final_score}%</strong></div>
                  <div><span>Issued</span><strong>{new Date(verified.issued_at).toLocaleDateString()}</strong></div>
                  <div><span>ID</span><strong>{verified.code}</strong></div>
                </div>
                <div className="pay-actions">
                  <a href={verified.pdf_url} target="_blank" rel="noreferrer" className="btn btn-peach">View PDF</a>
                </div>
              </>
            )}

            {verifyError && (
              <>
                <div className="pay-icon failed">✕</div>
                <h1>Not found</h1>
                <p>{verifyError.message ?? "No certificate found with this code."}</p>
              </>
            )}
          </div>
        </div>
      )}
    </div>
  );
}