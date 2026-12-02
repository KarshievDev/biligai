'use client';
import { createContext, useCallback, useContext, useEffect, useState } from 'react';
import { api, logout as apiLogout, login as apiLogin, Me, tokenStore } from './api';
import { disconnectSocket } from './socket';

interface AuthCtx {
  me: Me | null;
  loading: boolean;
  signIn: (phone: string, password: string) => Promise<Me>;
  signOut: () => Promise<void>;
}

const Ctx = createContext<AuthCtx | null>(null);

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [me, setMe] = useState<Me | null>(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    (async () => {
      if (tokenStore.get()) {
        try { setMe(await api<Me>('/me')); } catch { tokenStore.set(null); }
      }
      setLoading(false);
    })();
  }, []);

  const signIn = useCallback(async (phone: string, password: string) => {
    const u = await apiLogin(phone, password);
    setMe(u);
    return u;
  }, []);

  const signOut = useCallback(async () => {
    disconnectSocket();
    await apiLogout();
    setMe(null);
  }, []);

  return <Ctx.Provider value={{ me, loading, signIn, signOut }}>{children}</Ctx.Provider>;
}

export function useAuth(): AuthCtx {
  const c = useContext(Ctx);
  if (!c) throw new Error('AuthProvider yo\'q');
  return c;
}

export const homeFor = (role: Me['role']) =>
  role === 'ADMIN' ? '/admin' : role === 'TEACHER' ? '/teacher' : role === 'PARENT' ? '/parent' : '/unsupported';
