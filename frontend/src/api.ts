import type { Banner, Cart, Filters, Named, Order, OrderSummary, Product, ProductDetail, User } from "./types";

const API = import.meta.env.VITE_API_URL as string;
const TOKEN_KEY = "token";

// ---------- Token storage ----------
export function getToken(): string | null {
  try {
    return localStorage.getItem(TOKEN_KEY);
  } catch {
    return null;
  }
}
export function setToken(token: string) {
  try {
    localStorage.setItem(TOKEN_KEY, token);
  } catch {
    /* storage unavailable: login just won't persist */
  }
}
export function clearToken() {
  try {
    localStorage.removeItem(TOKEN_KEY);
  } catch {
    /* ignore */
  }
}

// ---------- Generic request ----------
async function request<T>(
  path: string,
  options: { method?: string; body?: unknown; signal?: AbortSignal } = {}
): Promise<T> {
  const headers: Record<string, string> = {};
  const token = getToken();
  if (token) headers.Authorization = `Bearer ${token}`;
  if (options.body !== undefined) headers["Content-Type"] = "application/json";

  const res = await fetch(`${API}${path}`, {
    method: options.method ?? "GET",
    headers,
    body: options.body !== undefined ? JSON.stringify(options.body) : undefined,
    signal: options.signal,
  });

  const data = await res.json().catch(() => null);
  if (!res.ok) {
    // The API sends { "error": "message" }, so show that message
    throw new Error(data?.error ?? `Request failed (${res.status})`);
  }
  return data as T;
}

// ---------- Products ----------
export function getProducts(
  filters: Filters,
  paging: { limit: number; offset: number },
  signal?: AbortSignal
) {
  const qs = new URLSearchParams();
  if (filters.q) qs.set("q", filters.q);
  if (filters.category) qs.set("category", filters.category);
  if (filters.region) qs.set("region", filters.region);
  qs.set("sort", filters.sort);
  qs.set("limit", String(paging.limit));
  qs.set("offset", String(paging.offset));
  return request<Product[]>(`/products?${qs}`, { signal });
}

export const getCategories = () => request<Named[]>("/categories");
export const getRegions = () => request<Named[]>("/regions");

export const getProduct = (id: string, signal?: AbortSignal) =>
  request<ProductDetail>(`/products/${encodeURIComponent(id)}`, { signal });

// ---------- Auth ----------
type AuthResponse = { token: string; user: User };

export const registerRequest = (email: string, password: string) =>
  request<AuthResponse>("/register", { method: "POST", body: { email, password } });

export const loginRequest = (email: string, password: string) =>
  request<AuthResponse>("/login", { method: "POST", body: { email, password } });

export const meRequest = () => request<{ user: User }>("/me");

export const logoutRequest = () => request<{ ok: boolean }>("/logout", { method: "POST" });

// ---------- Cart (items are identified by offer id) ----------
export const getCart = () => request<Cart>("/cart");

export const addToCart = (offerId: number, quantity = 1) =>
  request<Cart>("/cart", { method: "POST", body: { offer_id: offerId, quantity } });

export const setCartQuantity = (offerId: number, quantity: number) =>
  request<Cart>(`/cart/${offerId}`, { method: "PUT", body: { quantity } });

export const removeFromCart = (offerId: number) =>
  request<Cart>(`/cart/${offerId}`, { method: "DELETE" });

// ---------- Orders ----------
export const checkoutRequest = () => request<Order>("/checkout", { method: "POST" });
export const getOrders = () => request<OrderSummary[]>("/orders");
export const getOrder = (id: string) => request<Order>(`/orders/${encodeURIComponent(id)}`);
// ---------- Homepage blocks (each one has its own endpoint) ----------
export const getBanners = (signal?: AbortSignal) => request<Banner[]>("/home/banners", { signal });
export const getBestSellers = (signal?: AbortSignal) => request<Product[]>("/home/best-sellers", { signal });
export const getDeals = (signal?: AbortSignal) => request<Product[]>("/home/deals", { signal });