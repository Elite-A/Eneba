import { useEffect, useState } from "react";

export type AsyncState<T> = { data: T | null; error: string | null; loading: boolean };

// Runs a request once when the component appears.
// Pass a function that lives outside the component (like getBanners), so it never changes.
export function useAsync<T>(load: (signal: AbortSignal) => Promise<T>): AsyncState<T> {
  const [state, setState] = useState<AsyncState<T>>({ data: null, error: null, loading: true });

  useEffect(() => {
    const controller = new AbortController();
    load(controller.signal)
      .then((data) => setState({ data, error: null, loading: false }))
      .catch((e) => {
        if (e.name === "AbortError") return;
        setState({ data: null, error: e.message || "Something went wrong", loading: false });
      });
    return () => controller.abort();
  }, [load]);

  return state;
}