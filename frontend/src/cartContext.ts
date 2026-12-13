import { createContext, useContext } from "react";
import type { Cart, Order } from "./types";

export const EMPTY_CART: Cart = { items: [], total: 0, count: 0 };

export type CartState = {
  cart: Cart;
  add: (productId: number, quantity?: number) => Promise<void>;
  setQuantity: (productId: number, quantity: number) => Promise<void>;
  remove: (productId: number) => Promise<void>;
  checkout: () => Promise<Order>;
};

export const CartContext = createContext<CartState | null>(null);

export function useCart(): CartState {
  const ctx = useContext(CartContext);
  if (!ctx) throw new Error("useCart must be used inside <CartProvider>");
  return ctx;
}