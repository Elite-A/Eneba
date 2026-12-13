import { useEffect, useState } from "react";
import { Link, useParams } from "react-router-dom";
import { getProduct } from "../api";
import type { ProductDetail } from "../types";

const money = new Intl.NumberFormat("en-IE", { style: "currency", currency: "EUR" });

export default function ProductPage() {
  const { id } = useParams();
  const [product, setProduct] = useState<ProductDetail | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    window.scrollTo(0, 0);   // start at the top when opening a product

    const controller = new AbortController();
    setLoading(true);
    setError(null);
    setProduct(null);

    getProduct(id ?? "", controller.signal)
      .then((p) => {
        setProduct(p);
        setLoading(false);
      })
      .catch((e) => {
        if (e.name === "AbortError") return;
        setError(e.message || "Could not load this product.");
        setLoading(false);
      });

    return () => controller.abort();
  }, [id]);

  return (
    <main className="wrap section">
      <Link className="back" to="/">‹ Back to products</Link>

      {loading && <p className="note">Loading...</p>}
      {error && <p className="note error">{error}</p>}

      {product && <ProductDetails product={product} />}
    </main>
  );
}

function ProductDetails({ product }: { product: ProductDetail }) {
  const soldOut = product.stock === 0;
  const stockLabel = soldOut
    ? "Sold out"
    : product.stock <= 3
      ? `Only ${product.stock} left`
      : "In stock";
  const stockClass = soldOut ? "stock out" : product.stock <= 3 ? "stock low" : "stock";

  return (
    <div className="product">
      <div className="product-image">
        {product.image && <img src={product.image} alt={product.title} />}
        <span className="badge">{product.region}</span>
      </div>

      <div className="product-info">
        <h1>{product.title}</h1>
        <p className="card-meta">{product.categories.join(" · ")}</p>

        {product.rating !== null ? (
          <p className="rating">
            ★ {product.rating.toFixed(1)}{" "}
            <span className="rating-count">({product.review_count} reviews)</span>
          </p>
        ) : (
          <p className="rating-count">No reviews yet</p>
        )}

        <p className="product-desc">{product.description || "No description provided."}</p>

        <div className="buy-box">
          <div>
            <span className="from">Price</span>
            <strong className="product-price">{money.format(product.price)}</strong>
          </div>
          <span className={stockClass}>{stockLabel}</span>
          <button type="button" className="cta" disabled={soldOut}>
            Add to cart
          </button>
        </div>
      </div>
    </div>
  );
}