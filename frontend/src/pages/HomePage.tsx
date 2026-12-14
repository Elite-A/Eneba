import { useEffect, useState } from "react";
import { useSearchParams } from "react-router-dom";
import {
  getBanners,
  getBestSellers,
  getCategories,
  getDeals,
  getProducts,
  getRegions,
} from "../api";
import { useAsync } from "../useAsync";
import type { Filters, Named, Product } from "../types";
import HeroBanner from "../components/HeroBanner";
import ProductRail from "../components/ProductRail";
import CategoryRow from "../components/CategoryRow";
import ProductCard from "../components/ProductCard";

const PAGE_SIZE = 24;

export default function HomePage() {
  const [params] = useSearchParams();
  const q = params.get("q") ?? "";
  const searching = q !== "";

  // Each block loads from its own endpoint
  const banners = useAsync(getBanners);
  const bestSellers = useAsync(getBestSellers);
  const deals = useAsync(getDeals);

  // The catalog below the blocks
  const [category, setCategory] = useState<string | null>(null);
  const [region, setRegion] = useState("");
  const [sort, setSort] = useState<Filters["sort"]>("newest");

  const [products, setProducts] = useState<Product[]>([]);
  const [categories, setCategories] = useState<Named[]>([]);
  const [regions, setRegions] = useState<Named[]>([]);
  const [loading, setLoading] = useState(true);
  const [loadingMore, setLoadingMore] = useState(false);
  const [hasMore, setHasMore] = useState(false);
  const [error, setError] = useState<string | null>(null);

  // Categories and regions: load once
  useEffect(() => {
    getCategories().then(setCategories).catch(() => {});
    getRegions().then(setRegions).catch(() => {});
  }, []);

  // Catalog: reload from the start whenever a filter changes
  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setError(null);

    getProducts({ q, category, region, sort }, { limit: PAGE_SIZE, offset: 0 }, controller.signal)
      .then((list) => {
        setProducts(list);
        setHasMore(list.length === PAGE_SIZE);
        setLoading(false);
      })
      .catch((e) => {
        if (e.name === "AbortError") return;
        setError("Could not load products. Is the API running?");
        setLoading(false);
      });

    return () => controller.abort();
  }, [q, category, region, sort]);

  const loadMore = () => {
    setLoadingMore(true);
    getProducts({ q, category, region, sort }, { limit: PAGE_SIZE, offset: products.length })
      .then((more) => {
        setProducts((prev) => [...prev, ...more]);
        setHasMore(more.length === PAGE_SIZE);
      })
      .catch(() => setError("Could not load more products."))
      .finally(() => setLoadingMore(false));
  };

  const heading = q ? `Results for "${q}"` : category ?? "All products";

  return (
    <>
      {!searching && (
        <>
          {banners.loading && <div className="hero-skeleton" />}
          {banners.data && <HeroBanner banners={banners.data} />}

          <ProductRail
            title="Best sellers"
            products={bestSellers.data}
            loading={bestSellers.loading}
            error={bestSellers.error}
          />
          <ProductRail
            title="Deals"
            products={deals.data}
            loading={deals.loading}
            error={deals.error}
          />
        </>
      )}

      <CategoryRow categories={categories} active={category} onSelect={setCategory} />

      <main className="wrap section">
        <div className="section-head">
          <h2 id="products">{heading}</h2>

          <div className="selects">
            <select value={region} onChange={(e) => setRegion(e.target.value)} aria-label="Region">
              <option value="">All regions</option>
              {regions.map((r) => (
                <option key={r.id} value={r.name}>{r.name}</option>
              ))}
            </select>

            <select
              value={sort}
              onChange={(e) => setSort(e.target.value as Filters["sort"])}
              aria-label="Sort by"
            >
              <option value="newest">Newest</option>
              <option value="price_asc">Price: low to high</option>
              <option value="price_desc">Price: high to low</option>
            </select>
          </div>
        </div>

        {loading && <p className="note">Loading...</p>}
        {error && <p className="note error">{error}</p>}
        {!loading && !error && products.length === 0 && (
          <p className="note">No products found.</p>
        )}

        <div className="grid">
          {products.map((p) => (
            <ProductCard key={p.id} product={p} />
          ))}
        </div>

        {hasMore && !loading && (
          <div className="more">
            <button className="cta" onClick={loadMore} disabled={loadingMore}>
              {loadingMore ? "Loading..." : "Load more"}
            </button>
          </div>
        )}
      </main>
    </>
  );
}