import React, { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { Cart, Config, Customer, get, hasToken, post, setToken } from './api';

type Ctx = {
  config: Config | null;
  customer: Customer | null;
  cart: Cart | null;
  ready: boolean;
  refreshCart: () => Promise<void>;
  setCart: (c: Cart) => void;
  signIn: (token: string, customer: Customer) => Promise<void>;
  signOut: () => Promise<void>;
  refreshCustomer: () => Promise<void>;
};

const StoreContext = createContext<Ctx | null>(null);

export function StoreProvider({ children }: { children: React.ReactNode }) {
  const [config, setConfig] = useState<Config | null>(null);
  const [customer, setCustomer] = useState<Customer | null>(null);
  const [cart, setCart] = useState<Cart | null>(null);
  const [ready, setReady] = useState(false);

  const refreshCart = useCallback(async () => {
    try {
      setCart(await get<Cart>('/cart'));
    } catch {
      /* sepet açılamazsa boş görünür */
    }
  }, []);

  const refreshCustomer = useCallback(async () => {
    if (!(await hasToken())) {
      setCustomer(null);
      return;
    }
    try {
      setCustomer(await get<Customer>('/me'));
    } catch {
      setCustomer(null);
    }
  }, []);

  useEffect(() => {
    (async () => {
      try {
        setConfig(await get<Config>('/config'));
      } catch {
        /* ayarlar sonra yeniden denenir */
      }
      await Promise.all([refreshCustomer(), refreshCart()]);
      setReady(true);
    })();
  }, [refreshCart, refreshCustomer]);

  const signIn = useCallback(async (token: string, c: Customer) => {
    await setToken(token);
    setCustomer(c);
    await refreshCart();
  }, [refreshCart]);

  const signOut = useCallback(async () => {
    try {
      await post('/auth/logout');
    } catch {
      /* çevrim dışıysa da çıkış yapılır */
    }
    await setToken(null);
    setCustomer(null);
    await refreshCart();
  }, [refreshCart]);

  const value = useMemo(() => ({ config, customer, cart, ready, refreshCart, setCart, signIn, signOut, refreshCustomer }),
    [config, customer, cart, ready, refreshCart, signIn, signOut, refreshCustomer]);
  return <StoreContext.Provider value={value}>{children}</StoreContext.Provider>;
}

export function useStore(): Ctx {
  const c = useContext(StoreContext);
  if (!c) throw new Error('StoreProvider eksik');
  return c;
}
