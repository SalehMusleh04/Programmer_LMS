import { Link } from "react-router-dom";
import { BookOpen, Code2, Award } from "lucide-react";
import "../style/about.css";

export default function About() {
  return <div className="about-page">
    <header className="about-hero"><p className="about-kicker">/about</p><h1>About Athar</h1><p>A place to learn programming, put your knowledge into practice, and keep moving forward.</p><Link to="/courses" className="about-action">Explore courses</Link></header>
    <section className="about-intro"><div><p className="about-kicker">Our purpose</p><h2>Learn. Build. Grow.</h2></div><p>Athar connects learners with programming courses taught by instructors. Follow lessons at your own pace, practice what you learn, and track your progress along the way.</p></section>
    <section className="about-features" aria-label="Learning on Athar">
      <article><BookOpen aria-hidden="true" /><h3>Learn at your pace</h3><p>Explore courses and revisit your lessons whenever you need to.</p></article>
      <article><Code2 aria-hidden="true" /><h3>Put skills into practice</h3><p>Build your understanding through course activities and projects.</p></article>
      <article><Award aria-hidden="true" /><h3>See your progress</h3><p>Keep track of your learning and celebrate what you accomplish.</p></article>
    </section>
  </div>;
}
