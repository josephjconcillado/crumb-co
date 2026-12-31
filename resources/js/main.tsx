import { lazy, StrictMode, Suspense, type ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter, Link, Navigate, Route, Routes, useLocation } from 'react-router';
import { MotionConfig } from 'framer-motion';
import { Layout } from './components/Layout';
import { Empty, Failed, Skeleton } from './components/ui';
import { StoreProvider, useStore } from './lib/store';
import Home from './pages/Home';
import Shop from './pages/Shop';
import ProductPage from './pages/Product';
import Box from './pages/Box';
import { CartPage, PhotoCredits, Policies, Story } from './pages/Simple';
import { Forgot, Login, Register, Reset } from './pages/Auth';
const Checkout = lazy(() => import('./pages/Checkout'));
const Track = lazy(() => import('./pages/Track'));
const Account = lazy(() => import('./pages/Account'));
const Driver = lazy(() => import('./pages/Driver'));
const Admin = lazy(() => import('./admin/Admin'));

const Wait = () => <div className="wrap grid gap-5 py-10 md:grid-cols-3"><Skeleton className="h-72" /><Skeleton className="h-72" /><Skeleton className="h-72" /></div>;
function Guard({ role, children }: { role: string; children: ReactNode }) {
  const { user } = useStore(); const loc = useLocation();
  if (!user) return <Navigate to={`/login?next=${encodeURIComponent(loc.pathname + loc.search)}`} replace />;
  return user.role === role ? children : <Navigate to={user.role === 'admin' ? '/admin' : user.role === 'driver' ? '/driver' : '/account'} replace />;
}
function App() {
  const { ready, failed, reloadBoot } = useStore();
  if (!ready) return failed ? <Failed message="We could not reach the shop. Check your connection." retry={reloadBoot} /> : <Wait />;
  return (
    <Suspense fallback={<Wait />}>
      <Routes>
        <Route path="/admin/*" element={<Guard role="admin"><Admin /></Guard>} />
        <Route path="/driver" element={<Guard role="driver"><Driver /></Guard>} />
        <Route element={<Layout />}>
          <Route index element={<Home />} /><Route path="shop" element={<Shop />} /><Route path="shop/:slug" element={<ProductPage />} /><Route path="box" element={<Box />} /><Route path="story" element={<Story />} />
          <Route path="cart" element={<CartPage />} /><Route path="checkout" element={<Checkout />} /><Route path="track/:number?" element={<Track />} /><Route path="photo-credits" element={<PhotoCredits />} /><Route path="policies/:page" element={<Policies />} />
          <Route path="login" element={<Login />} /><Route path="register" element={<Register />} /><Route path="forgot-password" element={<Forgot />} /><Route path="reset-password" element={<Reset />} />
          <Route path="account" element={<Guard role="customer"><Account /></Guard>} />
          <Route path="*" element={<Empty title="This page has been eaten"><p>The link may be old, or typed wrong.</p><Link to="/shop" className="btn btn-dark mt-5">Go to the shop</Link></Empty>} />
        </Route>
      </Routes>
    </Suspense>
  );
}
createRoot(document.getElementById('root')!).render(<StrictMode><BrowserRouter><MotionConfig reducedMotion="user"><StoreProvider><App /></StoreProvider></MotionConfig></BrowserRouter></StrictMode>);
