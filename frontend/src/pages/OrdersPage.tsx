import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { getOrders } from "../api";
import { useAuth } from "../authContext";
import type { OrderSummary } from "../types";

const money = new Intl.NumberFormat("en-IE", { style: "currency", currency: "EUR" });

export default function OrdersPage({ onRequireLogin }: { onRequireLogin: () => void }) {
  const { user, loading: authLoading } = useAuth();
  const [orders, setOrders] = useState<OrderSummary[] | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!user) return;
    let cancelled = false;
    getOrders()
      .then((list) => {
        if (!cancelled) setOrders(list);
      })
      .catch((e) => {
        if (!cancelled) setError(e.message || "Could not load your orders.");
      });
    return () => {
      cancelled = true;
    };
  }, [user]);

  if (authLoading) {
    return <main className="wrap section"><p className="note">Loading...</p></main>;
  }

  if (!user) {
    return (
      <main className="wrap section">
        <h2>My orders</h2>
        <p className="note">Log in to see your orders.</p>
        <button className="cta" onClick={onRequireLogin}>Log in</button>
      </main>
    );
  }

  return (
    <main className="wrap section">
      <h2>My orders</h2>

      {error && <p className="note error">{error}</p>}
      {!orders && !error && <p className="note">Loading...</p>}
      {orders && orders.length === 0 && (
        <>
          <p className="note">You haven't ordered anything yet.</p>
          <Link className="cta" to="/">Browse products</Link>
        </>
      )}

      {orders?.map((o) => (
        <Link className="order-row" key={o.id} to={`/orders/${o.id}`}>
          <div>
            <strong>Order #{o.id}</strong>
            <p className="card-meta">{new Date(o.created_at).toLocaleString()}</p>
          </div>
          <span>{o.item_count} {o.item_count === 1 ? "item" : "items"}</span>
          <span className="order-status">{o.status}</span>
          <strong>{money.format(o.total)}</strong>
        </Link>
      ))}
    </main>
  );
}