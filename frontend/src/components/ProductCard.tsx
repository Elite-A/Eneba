import { Link } from "react-router-dom";
import type { Product } from "../types";

const money = new Intl.NumberFormat("en-IE", { style: "currency", currency: "EUR" });

export default function ProductCard({ product }: { product: Product }) {
  const soldOut = product.stock === 0;
  const onDeal = product.old_price !== null && (product.discount_percent ?? 0) > 0;

  return (
    <Link to={`/product/${product.id}`} className="card">
      <div className="card-img">
        {product.image && <img src={product.image} alt={product.title} loading="lazy" />}
        <span className="badge">{product.region}</span>
        {onDeal && <span className="discount">-{product.discount_percent}%</span>}
      </div>

      <div className="card-body">
        <h3>{product.title}</h3>
        <p className="card-meta">
          {product.categories.join(" · ")}
          {product.offer_count > 0 &&
            ` · ${product.offer_count} ${product.offer_count === 1 ? "offer" : "offers"}`}
        </p>

        <div className="card-bottom">
          <div>
            {onDeal && product.old_price !== null ? (
              <span className="old-price">{money.format(product.old_price)}</span>
            ) : (
              <span className="from">From</span>
            )}
            <strong className="price">{money.format(product.price)}</strong>
          </div>
          {soldOut ? (
            <span className="stock out">Sold out</span>
          ) : product.stock <= 3 ? (
            <span className="stock low">Only {product.stock} left</span>
          ) : (
            <span className="stock">In stock</span>
          )}
        </div>
      </div>
    </Link>
  );
}