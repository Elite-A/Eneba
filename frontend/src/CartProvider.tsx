import { useEffect, useState, type ReactNode } from "react";
import { addToCart, checkoutRequest, getCart, removeFromCart, setCartQuantity } from "./api";
import { useAuth } from "./authContext";
import { CartContext, EMPTY_CART } from "./cartContext";
import type { Cart } from "./types";

export default function CartProvider({ children }: { children: ReactNode }) {
  const { user } = useAuth();
  // Remember whose cart this is, so one user's cart never shows for another
  const [state, setState] = useState<{ userId: number; cart: Cart } | null>(null);

  const cart = user && state?.userId === user.id ? state.cart : EMPTY_CART;

  // Load the cart when someone logs in
  useEffect(() => {
    if (!user) return;
    let cancelled = false;
    getCart()
      .then((c) => {
        if (!cancelled) setState({ userId: user.id, cart: c });
      })
      .catch(() => {});
    return () => {
      cancelled = true;
    };
  }, [user]);

  const apply = (c: Cart) => {
    if (user) setState({ userId: user.id, cart: c });
  };

  const add = async (productId: number, quantity = 1) => apply(await addToCart(productId, quantity));
  const setQuantity = async (productId: number, quantity: number) =>
    apply(await setCartQuantity(productId, quantity));
  const remove = async (productId: number) => apply(await removeFromCart(productId));

  const checkout = async () => {
    try {
      const order = await checkoutRequest();
      apply(EMPTY_CART);   // the server emptied the cart
      return order;
    } catch (e) {
      // Stock may have changed, so show the latest cart before reporting the error
      getCart().then(apply).catch(() => {});
      throw e;
    }
  };

  return (
    <CartContext.Provider value={{ cart, add, setQuantity, remove, checkout }}>
      {children}
    </CartContext.Provider>
  );
}