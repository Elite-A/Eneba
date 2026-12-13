export type Product = {
  id: number;
  title: string;
  price: number;
  image: string | null;
  region: string;
  categories: string[];
  stock: number;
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
export type ProductDetail = Product & {
  description: string | null;
  rating: number | null;
  review_count: number;
  seller_id: number;
};
export type CartItem = {
  product_id: number;
  title: string;
  price: number;
  image: string | null;
  region: string;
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