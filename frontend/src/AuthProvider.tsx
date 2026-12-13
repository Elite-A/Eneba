import { useEffect, useState, type ReactNode } from "react";
import {
  clearToken,
  getToken,
  loginRequest,
  logoutRequest,
  meRequest,
  registerRequest,
  setToken,
} from "./api";
import { AuthContext } from "./authContext";
import type { User } from "./types";

export default function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>(null);
  // If a saved token exists, we are "loading" until the API confirms who it belongs to
  const [loading, setLoading] = useState<boolean>(() => getToken() !== null);

  useEffect(() => {
    if (!getToken()) return;
    meRequest()
      .then((r) => setUser(r.user))
      .catch(() => clearToken())   // token expired or invalid
      .finally(() => setLoading(false));
  }, []);

  const login = async (email: string, password: string) => {
    const r = await loginRequest(email, password);
    setToken(r.token);
    setUser(r.user);
  };

  const register = async (email: string, password: string) => {
    const r = await registerRequest(email, password);
    setToken(r.token);
    setUser(r.user);
  };

  const logout = async () => {
    try {
      await logoutRequest();   // deletes the token on the server
    } catch {
      /* even if this fails, log out locally */
    }
    clearToken();
    setUser(null);
  };

  return (
    <AuthContext.Provider value={{ user, loading, login, register, logout }}>
      {children}
    </AuthContext.Provider>
  );
}