import { Link } from "react-router-dom";
import atharLogo from "../../features/admin/assets/branding/athar-logo-merged-dark.svg";

export default function Footer() {
  return (
    <footer className="footer">
      <div className="footer-inner">
        <div>
          <Link to="/" className="navbar-logo">
            <img src={atharLogo} alt="Athar" className="site-brand-logo" />
          </Link>
          <p className="footer-text">Learn programming step by step with real instructors.</p>
        </div>
        <div className="footer-col">
          <h4>Explore</h4>
          <Link to="/verify">Verify a certificate</Link>
          <Link to="/about">About us</Link>
          <Link to="/courses">All courses</Link>
          <Link to="/courses?price=free">Free courses</Link>
        </div>
        <div className="footer-col">
          <h4>Account</h4>
          <Link to="/login">Sign in</Link>
          <Link to="/register">Register</Link>
        </div>
      </div>
      <p className="footer-copy">© {new Date().getFullYear()} Athar</p>
    </footer>
  );
}
