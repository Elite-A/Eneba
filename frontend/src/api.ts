import type { Filters, Named, Product } from "./types";

const API = import.meta.env.VITE_API_URL as string;

async function get<T>(path: string, signal?: AbortSignal): Promise<T> {
  const res = await fetch(`${API}${path}`, { signal });
  if (!res.ok) throw new Error(`Request failed (${res.status})`);
  return res.json();
}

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
  return get<Product[]>(`/products?${qs}`, signal);
}

export const getCategories = () => get<Named[]>("/categories");
export const getRegions = () => get<Named[]>("/regions");