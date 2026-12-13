import { useEffect, useState } from "react";
import { Link, useParams } from "react-router-dom";
import { getProduct } from "../api";
import { useAuth } from "../authContext";
import { useCart } from "../cartContext";
import type { ProductDetail } from "../types";

const money = new Intl.NumberFormat("en-IE", { style: "currency", currency: "EUR" });

export default function ProductPage({ onRequireLogin }: { onRequireLogin: () => void }) {
  const { id } = useParams();
  const [product, setProduct] = useState<ProductDetail | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    window.scrollTo(0, 0);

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

      {product && <ProductDetails key={product.id} product={product} onRequireLogin={onRequireLogin} />}
    </main>
  );
}

function ProductDetails({
  product,
  onRequireLogin,
}: {
  product: ProductDetail;
  onRequireLogin: () => void;
}) {
  const { user } = useAuth();
  const { add } = useCart();
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ ok: boolean; text: string } | null>(null);

  const soldOut = product.stock === 0;
  const stockLabel = soldOut
    ? "Sold out"
    : product.stock <= 3
      ? `Only ${product.stock} left`
      : "In stock";
  const stockClass = soldOut ? "stock out" : product.stock <= 3 ? "stock low" : "stock";

  const handleAdd = async () => {
    if (!user) {
      onRequireLogin();
      return;
    }
    setBusy(true);
    setMessage(null);
    try {
      await add(product.id);
      setMessage({ ok: true, text: "Added to your cart." });
    } catch (e) {
      setMessage({ ok: false, text: e instanceof Error ? e.message : "Could not add to cart." });
    } finally {
      setBusy(false);
    }
  };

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
          <button type="button" className="cta" disabled={soldOut || busy} onClick={handleAdd}>
            {busy ? "Adding..." : "Add to cart"}
          </button>

          {message && (
            <p className={message.ok ? "buy-msg ok" : "buy-msg err"} role="status">
              {message.text}{" "}
              {message.ok && <Link to="/cart">View cart</Link>}
            </p>
          )}
        </div>
      </div>
    </div>
  );
}