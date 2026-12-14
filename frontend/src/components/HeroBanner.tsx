import { useEffect, useState, type CSSProperties, type ReactNode } from "react";
import { Link } from "react-router-dom";
import type { Banner } from "../types";

// Internal links use the router, external ones open normally
function BannerLink(props: { to: string; className?: string; style?: CSSProperties; children: ReactNode }) {
  const { to, className, style, children } = props;
  if (/^https?:\/\//.test(to)) {
    return (
      <a className={className} style={style} href={to} target="_blank" rel="noopener noreferrer">
        {children}
      </a>
    );
  }
  return (
    <Link className={className} style={style} to={to}>
      {children}
    </Link>
  );
}

function backgroundStyle(b: Banner): CSSProperties {
  if (b.image_url) {
    return {
      backgroundImage: `linear-gradient(rgba(0,0,0,0.35), rgba(0,0,0,0.35)), url(${JSON.stringify(b.image_url)})`,
      backgroundSize: "cover",
      backgroundPosition: "center",
    };
  }
  return { background: b.background };
}

export default function HeroBanner({ banners }: { banners: Banner[] }) {
  const heroes = banners.filter((b) => b.slot === "hero");
  const tiles = banners.filter((b) => b.slot === "tile").slice(0, 3);

  const [index, setIndex] = useState(0);
  const [paused, setPaused] = useState(false);

  useEffect(() => {
    if (heroes.length < 2 || paused) return;
    const timer = setInterval(() => setIndex((i) => (i + 1) % heroes.length), 6000);
    return () => clearInterval(timer);
  }, [heroes.length, paused]);

  if (heroes.length === 0) return null;

  const current = index % heroes.length;
  const hero = heroes[current];

  return (
    <section className="hero">
      <div
        className="hero-main"
        style={backgroundStyle(hero)}
        onMouseEnter={() => setPaused(true)}
        onMouseLeave={() => setPaused(false)}
      >
        <div className="hero-content" key={hero.id}>
          {hero.kicker && <p className="hero-kicker">{hero.kicker}</p>}
          <h1>{hero.title}</h1>
          {hero.subtitle && <p className="hero-sub">{hero.subtitle}</p>}
          {hero.cta_label && (
            <BannerLink to={hero.link} className="cta">{hero.cta_label}</BannerLink>
          )}
        </div>

        {heroes.length > 1 && (
          <div className="hero-dots">
            {heroes.map((h, i) => (
              <button
                key={h.id}
                type="button"
                className={i === current ? "dot active" : "dot"}
                aria-label={`Show banner ${i + 1}`}
                onClick={() => setIndex(i)}
              />
            ))}
          </div>
        )}
      </div>

      {tiles.map((t) => (
        <BannerLink key={t.id} to={t.link} className="hero-tile" style={backgroundStyle(t)}>
          <strong>{t.title}</strong>
          {t.subtitle && <span>{t.subtitle}</span>}
        </BannerLink>
      ))}
    </section>
  );
}