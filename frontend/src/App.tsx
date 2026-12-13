import { useEffect, useState } from "react";
import { getCategories, getProducts, getRegions } from "./api";
import type { Filters, Named, Product } from "./types";
import Header from "./components/Header";
import HeroBanner from "./components/HeroBanner";
import CategoryRow from "./components/CategoryRow";
import ProductCard from "./components/ProductCard";
import Footer from "./components/Footer";
import AuthModal, { type AuthMode } from "./components/AuthModal";

const PAGE_SIZE = 24;

export default function App() {
  const [filters, setFilters] = useState<Filters>({
    q: "",
    category: null,
    region: "",
    sort: "newest",
  });
  const [authMode, setAuthMode] = useState<AuthMode | null>(null);
  const [products, setProducts] = useState<Product[]>([]);
  const [categories, setCategories] = useState<Named[]>([]);
  const [regions, setRegions] = useState<Named[]>([]);
  const [loading, setLoading] = useState(true);
  const [loadingMore, setLoadingMore] = useState(false);
  const [hasMore, setHasMore] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const changeFilters = (changes: Partial<Filters>) =>
    setFilters((f) => ({ ...f, ...changes }));

  // Categories and regions: load once
  useEffect(() => {
    getCategories().then(setCategories).catch(() => {});
    getRegions().then(setRegions).catch(() => {});
  }, []);

  // Products: reload from the start whenever a filter changes
  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setError(null);

    getProducts(filters, { limit: PAGE_SIZE, offset: 0 }, controller.signal)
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
  }, [filters]);

  const loadMore = () => {
    setLoadingMore(true);
    getProducts(filters, { limit: PAGE_SIZE, offset: products.length })
      .then((more) => {
        setProducts((prev) => [...prev, ...more]);
        setHasMore(more.length === PAGE_SIZE);
      })
      .catch(() => setError("Could not load more products."))
      .finally(() => setLoadingMore(false));
  };

  const heading = filters.q
    ? `Results for "${filters.q}"`
    : filters.category ?? "Trending products";

  return (
    <>
      <Header onSearch={(q) => changeFilters({ q })} onOpenAuth={setAuthMode} />
      <HeroBanner />
      <CategoryRow
        categories={categories}
        active={filters.category}
        onSelect={(category) => changeFilters({ category })}
      />

      <main className="wrap section">
        <div className="section-head">
          <h2 id="products">{heading}</h2>

          <div className="selects">
            <select
              value={filters.region}
              onChange={(e) => changeFilters({ region: e.target.value })}
              aria-label="Region"
            >
              <option value="">All regions</option>
              {regions.map((r) => (
                <option key={r.id} value={r.name}>{r.name}</option>
              ))}
            </select>

            <select
              value={filters.sort}
              onChange={(e) => changeFilters({ sort: e.target.value as Filters["sort"] })}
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

            <Footer />

      {authMode && (
        <AuthModal
          mode={authMode}
          onModeChange={setAuthMode}
          onClose={() => setAuthMode(null)}
        />
      )}
    </>
  );
}