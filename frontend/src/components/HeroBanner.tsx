export default function HeroBanner() {
  return (
    <section className="hero">
      <div className="hero-main">
        <div className="hero-content">
          <p className="hero-kicker">Winter sale</p>
          <h1>Game deals of the year</h1>
          <a className="cta" href="#products">Shop now</a>
        </div>
      </div>

      <a className="hero-tile tile-a" href="#products">
        <strong>MEGA<br />DEAL</strong>
        <span>Up to 60% off</span>
      </a>
      <a className="hero-tile tile-b" href="#products">
        <strong>VPN</strong>
        <span>from €0.99</span>
      </a>
      <a className="hero-tile tile-c" href="#products">
        <strong>NEW<br />ARRIVALS</strong>
        <span>Just added</span>
      </a>
    </section>
  );
}