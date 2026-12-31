import { AnimatePresence, motion } from 'framer-motion';
import { Plus } from 'lucide-react';
import { cx, small } from '@/lib/util';

export type Slot = { id: number; name: string; image: string } | null;
const COLS: Record<number, string> = { 4: 'grid-cols-2', 6: 'grid-cols-3', 12: 'grid-cols-4', 24: 'grid-cols-6' };

/** The open box, seen from above. The same object appears in the hero, the builder and the order page. */
export function BoxTray({ slots, onSlot, hint, className = '' }: { slots: Slot[]; onSlot?: (i: number) => void; hint?: number; className?: string }) {
  const n = slots.length;
  return (
    <div className={cx('tray rounded-[18px] p-[18px] sm:p-6', className)}>
      <div className={cx('grid gap-2 sm:gap-2.5', COLS[n] ?? 'grid-cols-4')}>
        {slots.map((s, i) => {
          const inner = (
            <AnimatePresence mode="popLayout" initial={false}>
              {s ? <motion.img key={s.id} src={n > 6 ? small(s.image) : s.image} alt="" className="cookie h-[94%] w-[94%] object-contain" initial={{ scale: 1.5, opacity: 0, rotate: -25 }} animate={{ scale: 1, opacity: 1, rotate: (i * 47) % 360 }} exit={{ scale: 1.25, opacity: 0 }} transition={{ type: 'spring', stiffness: 320, damping: 24 }} />
                : onSlot ? <Plus key="plus" className={cx('text-cookie-deep', hint === i ? 'h-9 w-9' : 'h-6 w-6 opacity-60')} aria-hidden /> : null}
            </AnimatePresence>
          );
          const cls = 'well grid aspect-square place-items-center overflow-visible rounded-[10px]';
          return onSlot ? <button type="button" key={i} onClick={() => onSlot(i)} className={cx(cls, 'transition-colors hover:bg-[#d3b68d]')} aria-label={s ? `Space ${i + 1}: ${s.name}. Tap to change` : `Space ${i + 1} is empty. Tap to add a cookie`}>{inner}</button> : <div key={i} className={cls}>{inner}</div>;
        })}
      </div>
    </div>
  );
}
