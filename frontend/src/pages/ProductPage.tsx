import { useEffect, useState } from "react";
import { Link, useParams } from "react-router-dom";
import { getProduct } from "../api";
import { useAuth } from "../authContext";
import { useCart } from "../cartContext";
import type { Offer, ProductDetail } from "../types";

const money = new Intl.NumberFormat("en-IE", { style: "currency", currency: "EUR" });

function stockInfo(stock: number) {
  if (stock === 0) return { label: "Sold out", className: "stock out" };
  if (stock <= 3) return { label: `Only ${stock} left`, className: "stock low" };
  return { label: "In stock", className: "stock" };
}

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

      {product && (
        <ProductDetails key={product.id} product={product} onRequireLogin={onRequireLogin} />
      )}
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
  const inStockOffers = product.offers.filter((o) => o.stock > 0);
  const stock = stockInfo(product.stock);
  // The API sends offers in stock first and cheapest first, so the best one is the first in stock
  const bestOfferId = inStockOffers.length > 1 ? inStockOffers[0].id : null;

  return (
    <>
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
              <span className="from">{product.price !== null ? "From" : "Price"}</span>
              <strong className="product-price">
                {product.price !== null ? money.format(product.price) : "—"}
              </strong>
            </div>
            <span className={stock.className}>{stock.label}</span>
            {inStockOffers.length > 0 && (
              <a className="cta" href="#offers">
                Compare {inStockOffers.length} {inStockOffers.length === 1 ? "offer" : "offers"}
              </a>
            )}
          </div>
        </div>
      </div>

      <section className="offers" id="offers">
        <h2>Offers from sellers</h2>

        {product.offers.length === 0 ? (
          <p className="note">There are no offers for this product yet.</p>
        ) : (
          <ul className="offer-list">
            {product.offers.map((offer) => (
              <OfferRow
                key={offer.id}
                offer={offer}
                best={offer.id === bestOfferId}
                onRequireLogin={onRequireLogin}
              />
            ))}
          </ul>
        )}
      </section>
    </>
  );
}

function OfferRow({
  offer,
  best,
  onRequireLogin,
}: {
  offer: Offer;
  best: boolean;
  onRequireLogin: () => void;
}) {
  const { user } = useAuth();
  const { add } = useCart();
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ ok: boolean; text: string } | null>(null);

  const soldOut = offer.stock === 0;
  const stock = stockInfo(offer.stock);

  const handleAdd = async () => {
    if (!user) {
      onRequireLogin();
      return;
    }
    setBusy(true);
    setMessage(null);
    try {
      await add(offer.id);
      setMessage({ ok: true, text: "Added to your cart." });
    } catch (e) {
      setMessage({ ok: false, text: e instanceof Error ? e.message : "Could not add to cart." });
    } finally {
      setBusy(false);
    }
  };

  return (
    <li className={soldOut ? "offer sold-out" : "offer"}>
      <div className="offer-seller">
        <strong>{offer.seller_name}</strong>
        {best && <span className="best">Best price</span>}
      </div>

      <span className={stock.className}>{stock.label}</span>

      <strong className="offer-price">
        {offer.old_price !== null && (
          <span className="old-price">{money.format(offer.old_price)}</span>
        )}
        {money.format(offer.price)}
      </strong>

      <button type="button" className="cta" disabled={soldOut || busy} onClick={handleAdd}>
        {busy ? "Adding..." : "Add to cart"}
      </button>

      {message && (
        <p className={message.ok ? "buy-msg ok" : "buy-msg err"} role="status">
          {message.text} {message.ok && <Link to="/cart">View cart</Link>}
        </p>
      )}
    </li>
  );
}