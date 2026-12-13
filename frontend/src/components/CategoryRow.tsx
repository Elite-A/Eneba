import { useRef } from "react";
import type { Named } from "../types";
import { ChevronLeft, ChevronRight } from "../icons";

// Simple emoji icons. Swap for SVG icons later if you like.
const ICONS: Record<string, string> = {
  Games: "🎮",
  "Gift cards": "🎁",
  Software: "💻",
};

type Props = {
  categories: Named[];
  active: string | null;
  onSelect: (name: string | null) => void;
};

export default function CategoryRow({ categories, active, onSelect }: Props) {
  const track = useRef<HTMLDivElement>(null);
  const scroll = (dir: number) =>
    track.current?.scrollBy({ left: dir * 320, behavior: "smooth" });

  return (
    <div className="wrap catrow">
      <button className="arrow" onClick={() => scroll(-1)} aria-label="Scroll left">
        <ChevronLeft />
      </button>

      <div className="catrow-track" ref={track}>
        <button className={active === null ? "cat active" : "cat"} onClick={() => onSelect(null)}>
          <span className="cat-icon">⭐</span>
          <span>All</span>
        </button>
        {categories.map((c) => (
          <button
            key={c.id}
            className={active === c.name ? "cat active" : "cat"}
            onClick={() => onSelect(c.name)}
          >
            <span className="cat-icon">{ICONS[c.name] ?? "🏷️"}</span>
            <span>{c.name}</span>
          </button>
        ))}
      </div>

      <button className="arrow" onClick={() => scroll(1)} aria-label="Scroll right">
        <ChevronRight />
      </button>
    </div>
  );
}