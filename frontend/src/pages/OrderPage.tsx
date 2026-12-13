import { useEffect, useState } from "react";
import { Link, useLocation, useParams } from "react-router-dom";
import { getOrder } from "../api";
import { useAuth } from "../authContext";
import type { Order } from "../types";

const money = new Intl.NumberFormat("en-IE", { style: "currency", currency: "EUR" });

export default function OrderPage({ onRequireLogin }: { onRequireLogin: () => void }) {
  const { id } = useParams();
  const { user, loading: authLoading } = useAuth();
  const justOrdered = (useLocation().state as { justOrdered?: boolean } | null)?.justOrdered;

  const [order, setOrder] = useState<Order | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!user) return;
    let cancelled = false;
    getOrder(id ?? "")
      .then((o) => {
        if (!cancelled) setOrder(o);
      })
      .catch((e) => {
        if (!cancelled) setError(e.message || "Could not load this order.");
      });
    return () => {
      cancelled = true;
    };
  }, [id, user]);

  if (authLoading) {
    return <main className="wrap section"><p className="note">Loading...</p></main>;
  }

  if (!user) {
    return (
      <main className="wrap section">
        <h2>Your order</h2>
        <p className="note">Log in to see your orders.</p>
        <button className="cta" onClick={onRequireLogin}>Log in</button>
      </main>
    );
  }

  return (
    <main className="wrap section">
      <Link className="back" to="/orders">‹ All orders</Link>

      {error && <p className="note error">{error}</p>}
      {!order && !error && <p className="note">Loading...</p>}

      {order && (
        <>
          {justOrdered && (
            <div className="thanks">
              <strong>Thank you for your order!</strong> Your keys are below. You can open this page
              again any time from "My orders".
            </div>
          )}

          <h2>Order #{order.id}</h2>
          <p className="card-meta">
            {new Date(order.created_at).toLocaleString()} · {order.status} ·{" "}
            <strong>{money.format(order.total)}</strong>
          </p>

          <div className="order-items">
            {order.items.map((item) => (
              <div className="order-item" key={item.product_id}>
                {item.image ? (
                  <img className="cart-thumb" src={item.image} alt="" />
                ) : (
                  <div className="cart-thumb" />
                )}
                <div>
                  <Link className="cart-title" to={`/product/${item.product_id}`}>{item.title}</Link>
                  <p className="card-meta">
                    {item.quantity} × {money.format(item.unit_price)}
                  </p>

                  {item.keys.length > 0 ? (
                    <ul className="keys">
                      {item.keys.map((k) => (
                        <KeyRow key={k} value={k} />
                      ))}
                    </ul>
                  ) : (
                    <p className="note">Keys are not available for this order.</p>
                  )}
                </div>
              </div>
            ))}
          </div>
        </>
      )}
    </main>
  );
}

function KeyRow({ value }: { value: string }) {
  const [copied, setCopied] = useState(false);

  const copy = async () => {
    try {
      await navigator.clipboard.writeText(value);
      setCopied(true);
      setTimeout(() => setCopied(false), 1500);
    } catch {
      /* clipboard unavailable: the key can still be selected by hand */
    }
  };

  return (
    <li className="key-row">
      <code>{value}</code>
      <button type="button" onClick={copy}>{copied ? "Copied" : "Copy"}</button>
    </li>
  );
}