import { Link } from "react-router-dom";

export default function Footer() {
  return (
    <footer className="footer">
      <div className="footer-inner">
        <div>
          <Link to="/" className="navbar-logo">
            <span className="logo-mark">{"</>"}</span>
            Programmer
          </Link>
          <p className="footer-text">Learn programming step by step with real instructors.</p>
        </div>
        <div className="footer-col">
          <h4>Explore</h4>
          <Link to="/verify">Verify a certificate</Link>
          
          <Link to="/courses">All courses</Link>
          <Link to="/courses?price=free">Free courses</Link>
        </div>
        <div className="footer-col">
          <h4>Account</h4>
          <Link to="/login">Sign in</Link>
          <Link to="/register">Register</Link>
        </div>
      </div>
      <p className="footer-copy">© {new Date().getFullYear()} Programmer LMS</p>
    </footer>
  );
}