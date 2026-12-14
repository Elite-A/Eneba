export type Product = {
  id: number;
  title: string;
  price: number;                    // cheapest offer that is in stock
  old_price: number | null;         // set on deals
  discount_percent: number | null;  // set on deals
  image: string | null;
  region: string;
  categories: string[];
  stock: number;                    // keys left across all offers
  offer_count: number;              // offers that are in stock
};

export type Offer = {
  id: number;
  seller_name: string;
  price: number;
  old_price: number | null;
  stock: number;
};

export type ProductDetail = {
  id: number;
  title: string;
  description: string | null;
  image: string | null;
  region: string;
  categories: string[];
  price: number | null;    // null when nothing is in stock
  stock: number;
  rating: number | null;
  review_count: number;
  offers: Offer[];
};

export type Banner = {
  id: number;
  slot: "hero" | "tile";
  kicker: string | null;
  title: string;
  subtitle: string | null;
  cta_label: string | null;
  link: string;
  background: string;
  image_url: string | null;
};

export type Named = { id: number; name: string };

export type Filters = {
  q: string;
  category: string | null;
  region: string;
  sort: "newest" | "price_asc" | "price_desc";
};

export type User = {
  id: number;
  email: string;
  role: "admin" | "mod" | "user" | "guest";
};

export type CartItem = {
  offer_id: number;
  product_id: number;
  title: string;
  image: string | null;
  region: string;
  seller_name: string;
  price: number;
  quantity: number;
  stock: number;
  line_total: number;
  problem: string | null;
};

export type Cart = { items: CartItem[]; total: number; count: number };

export type OrderStatus = "pending" | "paid" | "cancelled" | "refunded";

export type OrderItem = {
  product_id: number;
  title: string;
  image: string | null;
  quantity: number;
  unit_price: number;
  keys: string[];
};

export type Order = {
  id: number;
  status: OrderStatus;
  total: number;
  created_at: string;
  items: OrderItem[];
};

export type OrderSummary = {
  id: number;
  status: OrderStatus;
  total: number;
  created_at: string;
  item_count: number;
};