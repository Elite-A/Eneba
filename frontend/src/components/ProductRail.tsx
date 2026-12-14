import { useRef } from "react";
import type { Product } from "../types";
import ProductCard from "./ProductCard";
import { ChevronLeft, ChevronRight } from "../icons";

type Props = {
  title: string;
  products: Product[] | null;
  loading: boolean;
  error: string | null;
};

export default function ProductRail({ title, products, loading, error }: Props) {
  const track = useRef<HTMLDivElement>(null);
  const scroll = (dir: number) =>
    track.current?.scrollBy({ left: dir * 480, behavior: "smooth" });

  // A block with nothing to show disappears instead of leaving an empty gap
  if (!loading && !error && (!products || products.length === 0)) return null;

  const hasItems = products !== null && products.length > 0;

  return (
    <section className="wrap rail">
      <div className="rail-head">
        <h2>{title}</h2>
        {hasItems && (
          <div className="rail-arrows">
            <button type="button" onClick={() => scroll(-1)} aria-label="Scroll left">
              <ChevronLeft />
            </button>
            <button type="button" onClick={() => scroll(1)} aria-label="Scroll right">
              <ChevronRight />
            </button>
          </div>
        )}
      </div>

      {loading && <p className="note">Loading...</p>}
      {error && <p className="note error">Could not load this section.</p>}

      {hasItems && (
        <div className="rail-track" ref={track}>
          {products.map((p) => (
            <ProductCard key={p.id} product={p} />
          ))}
        </div>
      )}
    </section>
  );
}