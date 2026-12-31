import { useEffect, useRef, useState } from 'react';
import { motion, useMotionValue, useReducedMotion, useScroll, useSpring, useTransform, type MotionValue } from 'framer-motion';
import { Link } from 'react-router';

/* The roundest photographs. The others would hop along the counter. */
const ROW = ['brown-butter-classic', 'red-velvet', 'ginger-crackle', 'strawberry-cheesecake', 'triple-chip', 'lemon-crackle', 'pistachio-rose'];
const LEAN = [8, -20, 30, 0, -14, 40, 12];

/** Degrees a wheel of this size turns when it travels this far. */
const turn = (distance: number, size: number) => (size ? (distance / (Math.PI * size)) * 360 : 0);

export function RollingCookie({ src, x, size, lean = 0 }: { src: string; x: MotionValue<number>; size: number; lean?: number }) {
  const rotate = useTransform(x, (v) => lean + turn(v, size));
  return <motion.img src={src} alt="" draggable={false} style={{ rotate }} className="h-full w-full object-contain" />;
}

/** Cookies standing on a counter. They roll as far as the page scrolls, and never widen it. */
export function CookieCounter() {
  const box = useRef<HTMLDivElement>(null); const still = useReducedMotion(); const [size, setSize] = useState(0);
  useEffect(() => { const el = box.current!; const read = () => setSize(el.offsetHeight); read(); const o = new ResizeObserver(read); o.observe(el); return () => o.disconnect(); }, []);
  const { scrollY } = useScroll(); const raw = useTransform(scrollY, (y) => (still ? 0 : -y * 1.15)); const x = useSpring(raw, { stiffness: 260, damping: 40, mass: 0.4 });
  return (
    <div className="counter relative overflow-hidden" aria-hidden>
      <motion.div style={{ x }} className="flex w-max gap-[1.5vw] pl-5 sm:pl-8">
        {ROW.map((s, i) => <Link key={s} to={`/shop/${s}`} tabIndex={-1} className="block shrink-0"><div ref={i ? undefined : box} className="counter-cookie"><RollingCookie src={`/img/photos/${s}.webp`} x={x} size={size} lean={LEAN[i]} /></div></Link>)}
      </motion.div>
    </div>
  );
}

const STOPS: [string, string][] = [
  ['Baking', 'Your cookies are in the oven. We start when the order comes in.'],
  ['Packing', 'Your box is being filled and closed. Your four-digit PIN is already on this page.'],
  ['On the way', 'Your driver appears on a live map and moves as they do, with the distance left.'],
  ['Delivered', 'Give your driver the PIN once the box is in your hands.'],
];
/** An example order. The cookie rolls along the control that moves it. */
export function JourneyDemo() {
  const lane = useRef<HTMLDivElement>(null); const still = useReducedMotion(); const [step, setStep] = useState(2); const [w, setW] = useState(0); const size = w < 640 ? 84 : 168;
  useEffect(() => { const el = lane.current!; const o = new ResizeObserver(() => setW(el.offsetWidth)); o.observe(el); return () => o.disconnect(); }, []);
  const target = useMotionValue(0); const sprung = useSpring(target, { stiffness: 70, damping: 17 }); const x = still ? target : sprung;
  useEffect(() => { if (w) target.set((w / 4) * (step + 0.5) - size / 2); }, [step, w, size]);
  return (
    <div>
      <div ref={lane} className="relative" style={{ height: size - 4 }} aria-hidden><motion.div className="absolute left-0 top-0" style={{ x, width: size, height: size, opacity: w ? 1 : 0 }}><RollingCookie src="/img/photos/brown-butter-classic.webp" x={x} size={size} /></motion.div></div>
      <div className="on-dark relative grid grid-cols-4 overflow-hidden rounded-card bg-chocolate p-1.5 text-vanilla" role="group" aria-label="Example order, step by step">
        {STOPS.map(([t], i) => <button key={t} type="button" aria-pressed={i === step} onClick={() => setStep(i)} className={`min-h-14 rounded-[9px] px-1 font-semibold max-sm:text-[15px] ${i === step ? 'bg-vanilla text-chocolate' : 'hover:bg-cookie-deep'}`}>{t}</button>)}
      </div>
      <p className="mt-6 min-h-[5.4em] max-w-xl text-lg sm:min-h-[3.2em] sm:text-xl" aria-live="polite">{STOPS[step][1]}</p>
    </div>
  );
}
