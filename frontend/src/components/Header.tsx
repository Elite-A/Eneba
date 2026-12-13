import { useState } from "react";
import { Link } from "react-router-dom";
import { CartIcon, HeartIcon, MenuIcon, SearchIcon, UserIcon } from "../icons";
import { useAuth } from "../authContext";
import { useCart } from "../cartContext";
import type { AuthMode } from "./AuthModal";

// Placeholder links for the second row. Replace with real pages later.
const NAV_LINKS = ["Cheap games", "Software", "Gift cards", "Deals", "New releases"];

type Props = {
  onSearch: (q: string) => void;
  onOpenAuth: (mode: AuthMode) => void;
};

export default function Header({ onSearch, onOpenAuth }: Props) {
  const [text, setText] = useState("");
  const { user, loading, logout } = useAuth();
  const { cart } = useCart();

  return (
    <header className="site-header">
      <div className="top">
        <div className="wrap top-inner">
          <Link className="brand" to="/">
            <svg className="logo" viewBox="0 0 32 32" aria-hidden="true">
              <rect width="32" height="32" rx="9" fill="#28e1ea" />
              <path d="M9 9h14v3H13v3h8v3h-8v3h10v3H9z" fill="#4b00a5" />
            </svg>
            <span className="brand-name">eneba</span>
          </Link>

          <form
            className="search"
            onSubmit={(e) => {
              e.preventDefault();
              onSearch(text.trim());
            }}
          >
            <button type="submit" className="search-btn" aria-label="Search">
              <SearchIcon />
            </button>
            <input
              type="text"
              value={text}
              onChange={(e) => setText(e.target.value)}
              placeholder="Search for games, gift cards and more"
            />
          </form>

          <div className="top-actions">
            <button type="button" className="text-btn">Global | EUR</button>
            <button type="button" className="icon-btn" aria-label="Wishlist"><HeartIcon /></button>
            <Link to="/cart" className="icon-btn cart-link" aria-label={`Cart, ${cart.count} items`}>
              <CartIcon />
              {cart.count > 0 && <span className="cart-badge">{cart.count}</span>}
            </Link>

            <div className="auth">
              <UserIcon />
              {loading ? null : user ? (
 		<>
                  <span className="user-email" title={user.email}>{user.email}</span>
                  <span>|</span>
                  <Link to="/orders" className="text-btn">My orders</Link>
                  <span>|</span>
                  <button type="button" className="text-btn" onClick={logout}>Log out</button>
                </>
              ) : (
                <>
                  <button type="button" className="text-btn" onClick={() => onOpenAuth("login")}>
                    Log in
                  </button>
                  <span>|</span>
                  <button type="button" className="text-btn" onClick={() => onOpenAuth("register")}>
                    Register
                  </button>
                </>
              )}
            </div>
          </div>
        </div>
      </div>

      <nav className="subnav">
        <div className="wrap subnav-inner">
          <button type="button" className="menu-btn"><MenuIcon /> Categories</button>
          {NAV_LINKS.map((label) => (
            <Link key={label} to="/">{label}</Link>
          ))}
        </div>
      </nav>
    </header>
  );
}