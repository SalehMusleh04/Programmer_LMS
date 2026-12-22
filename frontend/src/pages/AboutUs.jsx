import { Link } from "react-router-dom";
import { ArrowRight, Award, BookOpen, Code2, HeartHandshake, Sparkles, Users } from "lucide-react";
import "../style/about.css";

const values = [
  {
    icon: <BookOpen size={22} />,
    number: "01",
    title: "Learning with purpose",
    text: "Clear lessons, thoughtful practice, and real feedback turn curiosity into lasting skills.",
  },
  {
    icon: <Code2 size={22} />,
    number: "02",
    title: "Projects that matter",
    text: "Every concept leads to something you can build, share, and feel proud of.",
  },
  {
    icon: <HeartHandshake size={22} />,
    number: "03",
    title: "People come first",
    text: "We make technology feel approachable, welcoming, and possible for everyone.",
  },
];

const team = [
  { name: "Lina Haddad", role: "Head of Learning", initials: "LH", tone: "lime" },
  { name: "Omar Saleh", role: "Product Lead", initials: "OS", tone: "peach" },
  { name: "Maya Nasser", role: "Community Manager", initials: "MN", tone: "blue" },
  { name: "Zaid Khalil", role: "Lead Instructor", initials: "ZK", tone: "yellow" },
];

export default function AboutUs() {
  return (
    <div className="about-page">
      <section className="about-hero" aria-labelledby="about-title">
        <div className="about-hero-copy">
          <p className="about-eyebrow"><span /> Our story</p>
          <h1 id="about-title">We make learning<br /><em>feel possible.</em></h1>
          <p className="about-lead">
            Athar is a learning community where curiosity becomes capability, and every new skill opens another door.
          </p>
          <Link className="about-primary-action" to="/courses">
            Explore our courses <ArrowRight size={17} />
          </Link>
        </div>

        <div className="about-hero-art" aria-label="Athar community illustration">
          <div className="about-art-grid" />
          <div className="about-art-card about-art-card-main">
            <span className="about-art-kicker">This week</span>
            <strong>3 new skills</strong>
            <div className="about-progress"><span /></div>
            <small>Keep going. You are almost there.</small>
          </div>
          <div className="about-art-card about-art-card-award">
            <span><Award size={20} /></span>
            <div><strong>Certificate</strong><small>Project complete</small></div>
          </div>
          <div className="about-art-card about-art-card-community">
            <span className="about-avatar about-avatar-one">L</span>
            <span className="about-avatar about-avatar-two">O</span>
            <span className="about-avatar about-avatar-three">M</span>
            <div><strong>12k+</strong><small>curious learners</small></div>
          </div>
          <Sparkles className="about-art-spark" size={38} />
        </div>
      </section>

      <section className="about-intro" aria-labelledby="about-mission">
        <div className="about-intro-label">
          <span>01</span>
          <p>Why we exist</p>
        </div>
        <div className="about-intro-copy">
          <h2 id="about-mission">A more human way<br />to learn <em>technology.</em></h2>
          <p>
            We started Athar with one simple belief: learning to code should feel less intimidating and more like a journey
            you can actually enjoy. That means practical lessons, generous guidance, and a community beside you.
          </p>
        </div>
      </section>

      <section className="about-stats" aria-label="Athar community statistics">
        <article><strong>12k+</strong><span>Active learners</span></article>
        <article><strong>180+</strong><span>Practical courses</span></article>
        <article><strong>42</strong><span>Expert instructors</span></article>
        <article><strong>96%</strong><span>Would recommend Athar</span></article>
      </section>

      <section className="about-values" aria-labelledby="about-values-title">
        <div className="about-section-heading">
          <p>What guides us</p>
          <h2 id="about-values-title">Built around <em>real growth.</em></h2>
        </div>
        <div className="about-values-grid">
          {values.map((value) => (
            <article key={value.number}>
              <div className="about-value-top">
                <span className="about-value-icon">{value.icon}</span>
                <span className="about-value-number">{value.number}</span>
              </div>
              <h3>{value.title}</h3>
              <p>{value.text}</p>
            </article>
          ))}
        </div>
      </section>

      <section className="about-team" aria-labelledby="about-team-title">
        <div className="about-team-heading">
          <div>
            <p>Meet the team</p>
            <h2 id="about-team-title">Curious people,<br /><em>working together.</em></h2>
          </div>
          <p>The minds behind your learning experience, united by a belief that education works better with heart.</p>
        </div>
        <div className="about-team-grid">
          {team.map((person) => (
            <article key={person.name}>
              <div className={`about-team-portrait about-team-portrait-${person.tone}`}>
                <span>{person.initials}</span>
                <div className="about-team-orbit" />
              </div>
              <h3>{person.name}</h3>
              <p>{person.role}</p>
            </article>
          ))}
        </div>
      </section>

      <section className="about-cta" aria-labelledby="about-cta-title">
        <div>
          <p><Users size={16} /> Join the community</p>
          <h2 id="about-cta-title">Your next chapter<br />can start <em>today.</em></h2>
        </div>
        <Link className="about-primary-action" to="/register">
          Start learning free <ArrowRight size={17} />
        </Link>
      </section>
    </div>
  );
}
