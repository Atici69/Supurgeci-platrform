import Constants from 'expo-constants';
import * as SecureStore from 'expo-secure-store';
import AsyncStorage from '@react-native-async-storage/async-storage';

/** Süpürgeci mağaza API'si (/api/app/v1). Üyelik anahtarı güvenli depoda, sepet anahtarı uygulama deposunda tutulur. */
const BASE: string = (Constants.expoConfig?.extra as { apiUrl?: string } | undefined)?.apiUrl ?? 'https://supurgeci.com.tr/api/app/v1';
const TOKEN_KEY = 'spa_token';
const CART_KEY = 'spa_cart';

let token: string | null = null;
let cartToken: string | null = null;
let loaded = false;

export class ApiError extends Error {
  constructor(message: string, public status: number) {
    super(message);
  }
}

async function load(): Promise<void> {
  if (loaded) return;
  token = await SecureStore.getItemAsync(TOKEN_KEY);
  cartToken = await AsyncStorage.getItem(CART_KEY);
  loaded = true;
}

export async function setToken(t: string | null): Promise<void> {
  token = t;
  if (t) await SecureStore.setItemAsync(TOKEN_KEY, t);
  else await SecureStore.deleteItemAsync(TOKEN_KEY);
}

async function setCartToken(t: string): Promise<void> {
  if (t && t !== cartToken) {
    cartToken = t;
    await AsyncStorage.setItem(CART_KEY, t);
  }
}

export async function hasToken(): Promise<boolean> {
  await load();
  return !!token;
}

export async function request<T>(method: 'GET' | 'POST', path: string, body?: object): Promise<T> {
  await load();
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (body) headers['Content-Type'] = 'application/json';
  if (token) headers.Authorization = `Bearer ${token}`;
  if (cartToken) headers['X-Cart-Token'] = cartToken;
  let res: Response;
  try {
    res = await fetch(BASE + path, { method, headers, body: body ? JSON.stringify(body) : undefined });
  } catch {
    throw new ApiError('İnternet bağlantınızı kontrol edip tekrar deneyin.', 0);
  }
  const json = (await res.json().catch(() => ({}))) as { data?: T & { cart_token?: string }; error?: string };
  if (res.status === 401 && token) {
    await setToken(null); // anahtar geçersizleşmiş: misafir olarak devam
  }
  if (!res.ok) {
    throw new ApiError(json.error ?? 'Bir sorun oluştu, tekrar deneyin.', res.status);
  }
  const data = json.data as T & { cart_token?: string };
  if (data && typeof data === 'object' && typeof data.cart_token === 'string') {
    await setCartToken(data.cart_token);
  }
  return data as T;
}

export const get = <T,>(path: string) => request<T>('GET', path);

/** data ile birlikte meta da gereken uç noktalar (sayfalı listeler) */
export async function requestRaw<T>(path: string): Promise<T> {
  await load();
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (token) headers.Authorization = `Bearer ${token}`;
  let res: Response;
  try {
    res = await fetch(BASE + path, { headers });
  } catch {
    throw new ApiError('İnternet bağlantınızı kontrol edip tekrar deneyin.', 0);
  }
  const json = (await res.json().catch(() => ({}))) as T & { error?: string };
  if (!res.ok) throw new ApiError(json.error ?? 'Bir sorun oluştu, tekrar deneyin.', res.status);
  return json;
}
export const post = <T,>(path: string, body: object = {}) => request<T>('POST', path, body);

/* ---------------------------------------------------------------- tipler */

export type ProductCard = {
  id: number;
  name: string;
  brand: string;
  price: number;
  compare_price: number | null;
  discount_percent: number;
  in_stock: boolean;
  condition: string;
  rating: number;
  review_count: number;
  image: string | null;
  url: string;
};

export type Variant = { id: number; title: string; options: Record<string, string>; price: number; in_stock: boolean; active: boolean };

export type ProductDetail = ProductCard & {
  description: string;
  sku: string;
  images: { large: string; thumb: string }[];
  specs: { name: string; value: string }[];
  options: { id: number; name: string; values: string[] }[];
  variants: Variant[];
  is_favorite: boolean;
  stock: number | null;
  warranty: string;
  shipping_note: string;
  exchange_days: number;
  reviews: { name: string; rating: number; title: string; body: string; date: string }[];
  related: ProductCard[];
};

export type Home = {
  sliders: { title: string; subtitle: string; image: string; mobile_image: string | null; link: string }[];
  categories: { id: number; name: string; image: string | null }[];
  deals: { product: ProductCard; deal_price: number; original_price: number; ends_at: string; stock_left: number | null }[];
  sections: { key: string; title: string; products: ProductCard[] }[];
  brands: { id: number; name: string; logo: string | null }[];
};

export type Config = {
  store_name: string;
  free_shipping_limit: number;
  whatsapp: string;
  phone: string;
  email: string;
  announcements: string[];
  pages: { title: string; url: string }[];
  buyback_url: string;
  web_url: string;
  min_app_version: string;
  sorts: Record<string, string>;
};

export type CartItem = { id: number; product_id: number; variant_id: number; name: string; variant: string; qty: number; price: number; line_total: number; image: string | null; problem: string | null };
export type Cart = {
  cart_token: string;
  items: CartItem[];
  coupon: string;
  totals: { count: number; subtotal: number; discount: number; discounts: { label: string; amount: number }[]; points: number; shipping: number; free_shipping_left: number; grand_total: number };
};

export type Customer = { id: number; email: string; first_name: string; last_name: string; phone: string; points: number };
export type Address = { id: number; title: string; full_name: string; phone: string; city: string; district: string; address: string; postcode?: string };

export type OrderSummary = { number: string; status: string; status_label: string; payment_status: string; grand_total: number; created_at: string; item_count: number };
export type OrderDetail = OrderSummary & {
  items: { name: string; variant: string; qty: number; price: number; line_total: number; image: string | null }[];
  subtotal: number;
  discount: number;
  shipping: number;
  payment_method: string;
  installments: number;
  shipping_address: Partial<Address>;
  carrier: string;
  tracking_number: string;
  history: { status: string; note: string; date: string }[];
  pay_url: string | null;
  web_url: string;
};

export type CheckoutOptions = {
  payment_methods: { code: string; label: string; description: string }[];
  cities: string[];
  addresses: Address[];
  email: string;
  points: number;
  terms_url: string;
  info_url: string;
  cart: Cart;
};
