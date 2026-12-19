"use client";

import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from "react";
import { useRouter } from "next/navigation";
import { ApiError } from "@/lib/api-client";
import { authApi } from "./api";
import type { User } from "./types";

type AuthState = {
  user: User | null;
  logout: () => Promise<void>;
};

const AuthContext = createContext<AuthState | null>(null);

/**
 * Guards the authenticated area: loads the current user and sends guests to /login.
 * The backend is still the real authorization boundary; this only drives the UI.
 */
export function AuthProvider({ children }: { children: ReactNode }) {
  const router = useRouter();
  const [user, setUser] = useState<User | null>(null);
  const [failed, setFailed] = useState<string | null>(null);

  useEffect(() => {
    let active = true;
    authApi
      .me()
      .then((me) => active && setUser(me))
      .catch((error: unknown) => {
        if (!active) return;
        if (error instanceof ApiError && error.status === 401) router.replace("/login");
        else setFailed(error instanceof Error ? error.message : "Could not load your account.");
      });
    return () => {
      active = false;
    };
  }, [router]);

  const logout = useCallback(async () => {
    await authApi.logout().catch(() => undefined);
    router.replace("/login");
  }, [router]);

  if (failed) {
    return <p className="p-8 text-sm text-red-600">{failed}</p>;
  }
  if (!user) {
    return <p className="p-8 text-sm text-muted">Loading…</p>;
  }

  return <AuthContext.Provider value={{ user, logout }}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthState {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error("useAuth must be used inside <AuthProvider>.");
  return ctx;
}
