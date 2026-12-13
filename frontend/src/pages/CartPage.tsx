import { useState } from "react";
import { Link } from "react-router-dom";
import { useAuth } from "../authContext";
import { useCart } from "../cartContext";

const money = new Intl.NumberFormat("en-IE", { style: "currency", currency: "EUR" });

export default function CartPage({ onRequireLogin }: { onRequireLogin: () => void }) {
  const { user, loading } = useAuth();
  const { cart, setQuantity, remove } = useCart();
  const [error, setError] = useState<string | null>(null);

  // Runs a cart action and shows the API's error message if it fails
  const run = async (action: () => Promise<void>) => {
    setError(null);
    try {
      await action();
    } catch (e) {
      setError(e instanceof Error ? e.message : "Something went wrong.");
    }
  };

  if (loading) {
    return <main className="wrap section"><p className="note">Loading...</p></main>;
  }

  if (!user) {
    return (
      <main className="wrap section">
        <h2>Your cart</h2>
        <p className="note">Log in to see your cart.</p>
        <button className="cta" onClick={onRequireLogin}>Log in</button>
      </main>
    );
  }

  if (cart.items.length === 0) {
    return (
      <main className="wrap section">
        <h2>Your cart</h2>
        <p className="note">Your cart is empty.</p>
        <Link className="cta" to="/">Browse products</Link>
      </main>
    );
  }

  return (
    <main className="wrap section">
      <h2>Your cart ({cart.count})</h2>
      {error && <p className="note error" role="alert">{error}</p>}

      <div className="cart-layout">
        <div>
          {cart.items.map((item) => (
            <div className="cart-item" key={item.product_id}>
              {item.image ? (
                <img className="cart-thumb" src={item.image} alt="" />
              ) : (
                <div className="cart-thumb" />
              )}

              <div>
                <Link className="cart-title" to={`/product/${item.product_id}`}>{item.title}</Link>
                <p className="card-meta">{item.region} · {money.format(item.price)} each</p>
                {item.problem && <p className="cart-problem">{item.problem}</p>}
              </div>

              <div className="qty">
                <button
                  aria-label="Decrease quantity"
                  disabled={item.quantity <= 1}
                  onClick={() => run(() => setQuantity(item.product_id, item.quantity - 1))}
                >
                  −
                </button>
                <span>{item.quantity}</span>
                <button
                  aria-label="Increase quantity"
                  disabled={item.quantity >= item.stock}
                  onClick={() => run(() => setQuantity(item.product_id, item.quantity + 1))}
                >
                  +
                </button>
              </div>

              <div className="cart-line">
                {money.format(item.line_total)}
                <div>
                  <button className="cart-remove" onClick={() => run(() => remove(item.product_id))}>
                    Remove
                  </button>
                </div>
              </div>
            </div>
          ))}
        </div>

        <aside className="summary">
          <div className="summary-row">
            <span>Items</span>
            <span>{cart.count}</span>
          </div>
          <div className="summary-row">
            <span>Total</span>
            <strong className="summary-total">{money.format(cart.total)}</strong>
          </div>
          <button className="cta" disabled title="Coming in the next step">Checkout</button>
        </aside>
      </div>
    </main>
  );
}