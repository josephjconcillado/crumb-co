import { useEffect, useRef } from 'react';
import * as maplibregl from 'maplibre-gl';
import type { StyleSpecification } from 'maplibre-gl';
import 'maplibre-gl/dist/maplibre-gl.css';
import workerUrl from 'maplibre-gl/dist/maplibre-gl-worker.mjs?worker&url';
import { useStore } from '@/lib/store';

maplibregl.setWorkerUrl(workerUrl);

export type Pin = { id: string; lat: number; lng: number; kind: 'bakery' | 'home' | 'driver' | 'order' | 'idle'; label: string; heading?: number | null };
const BLANK: StyleSpecification = { version: 8, sources: {}, layers: [{ id: 'bg', type: 'background', paint: { 'background-color': '#EFE3CE' } }] };
const GLYPH: Record<Pin['kind'], [string, string, string]> = {
  bakery: ['#35231C', '#FFF8EE', '<path d="M4 10h16l-1.200-5H5.200L4 10Zm1 1v8h14v-8M10 19v-5h4v5"/>'],
  home: ['#D87979', '#35231C', '<path d="m4 11 8-7 8 7M6 10v9h12v-9"/>'],
  order: ['#C58B52', '#35231C', '<path d="M4 8h16v11H4zM4 8l2-4h12l2 4M12 4v4"/>'],
  driver: ['#4C5E30', '#FFF8EE', '<path d="M12 3 5 20l7-4 7 4L12 3Z"/>'],
  idle: ['#A6B58A', '#35231C', '<circle cx="12" cy="12" r="5"/>'],
};
let stylePromise: Promise<string | StyleSpecification> | null = null;
/** Falls back to a plain background, so pins and routes still work when the tile server is down. */
const loadStyle = (url: string) => (stylePromise ??= fetch(url).then((r) => (r.ok ? r.json() : BLANK)).catch(() => { stylePromise = null; return BLANK; }));

type Props = { pins: Pin[]; routes?: { id: string; line: [number, number][]; dashed?: boolean }[]; className?: string; onPick?: (p: { lat: number; lng: number }) => void; onPin?: (id: string) => void; fitKey?: string; label: string };
export default function LiveMap({ pins, routes = [], className = '', onPick, onPin, fitKey = '', label }: Props) {
  const { settings } = useStore(); const box = useRef<HTMLDivElement>(null); const map = useRef<maplibregl.Map | null>(null); const marks = useRef(new Map<string, { m: maplibregl.Marker; raf: number }>());
  const cb = useRef({ onPick, onPin }); cb.current = { onPick, onPin }; const latest = useRef({ pins, routes }); latest.current = { pins, routes };

  const drawRoutes = () => {
    const m = map.current; if (!m?.isStyleLoaded()) return;
    const data: any = { type: 'FeatureCollection', features: latest.current.routes.filter((r) => r.line?.length > 1).map((r) => ({ type: 'Feature', properties: { dashed: !!r.dashed }, geometry: { type: 'LineString', coordinates: r.line } })) };
    const src = m.getSource('routes') as maplibregl.GeoJSONSource | undefined; if (src) { src.setData(data); return; }
    m.addSource('routes', { type: 'geojson', data });
    m.addLayer({ id: 'r1', type: 'line', source: 'routes', filter: ['!', ['get', 'dashed']], layout: { 'line-cap': 'round', 'line-join': 'round' }, paint: { 'line-color': '#35231C', 'line-width': 5 } });
    m.addLayer({ id: 'r2', type: 'line', source: 'routes', filter: ['get', 'dashed'], layout: { 'line-cap': 'round' }, paint: { 'line-color': '#8B5E3C', 'line-width': 4, 'line-dasharray': [1, 2] } });
  };
  const fit = () => { const m = map.current, p = latest.current.pins; if (!m || !p.length) return; const b = new maplibregl.LngLatBounds(); p.forEach((x) => b.extend([x.lng, x.lat])); latest.current.routes.forEach((r) => r.line?.forEach((c) => b.extend(c))); m.fitBounds(b, { padding: { top: 70, bottom: 60, left: 55, right: 55 }, maxZoom: 15, duration: 600 }); };

  useEffect(() => {
    let gone = false;
    loadStyle(settings.map_style).then((style) => {
      if (gone || !box.current) return; const c = latest.current.pins[0];
      const m = new maplibregl.Map({ container: box.current, style, center: c ? [c.lng, c.lat] : [-79.4, 43.65], zoom: 12, attributionControl: { compact: true }, cooperativeGestures: matchMedia('(pointer: coarse)').matches });
      m.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'bottom-right'); map.current = m;
      m.on('load', () => { drawRoutes(); fit(); }); m.on('click', (e) => cb.current.onPick?.({ lat: e.lngLat.lat, lng: e.lngLat.lng })); m.on('error', () => {}); sync(); fit();
    });
    return () => { gone = true; marks.current.forEach((x) => cancelAnimationFrame(x.raf)); marks.current.clear(); map.current?.remove(); map.current = null; };
  }, []);

  const sync = () => {
    const m = map.current; if (!m) return; const seen = new Set<string>();
    for (const p of latest.current.pins) {
      seen.add(p.id); const old = marks.current.get(p.id);
      if (!old) {
        const [bg, fg, path] = GLYPH[p.kind]; const el = document.createElement(cb.current.onPin ? 'button' : 'div');
        el.setAttribute('aria-label', p.label); el.title = p.label; el.style.cssText = `width:42px;height:42px;border-radius:50%;background:${bg};border:3px solid #FFF8EE;box-shadow:0 3px 9px rgb(53 35 28/.45);display:grid;place-items:center`;
        el.innerHTML = `<svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="${fg}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round">${path}</svg>`;
        el.onclick = (e) => { if (cb.current.onPin) { e.stopPropagation(); cb.current.onPin(p.id); } };
        const mk = new maplibregl.Marker({ element: el, draggable: !!cb.current.onPick && p.kind === 'home' }).setLngLat([p.lng, p.lat]).addTo(m);
        mk.on('dragend', () => { const l = mk.getLngLat(); cb.current.onPick?.({ lat: l.lat, lng: l.lng }); }); marks.current.set(p.id, { m: mk, raf: 0 });
      } else {
        cancelAnimationFrame(old.raf); const a = old.m.getLngLat(), t0 = performance.now(), dur = p.kind === 'driver' ? 4000 : 0; // glide between GPS points
        const go = (t: number) => { const k = dur ? Math.min(1, (t - t0) / dur) : 1; old.m.setLngLat([a.lng + (p.lng - a.lng) * k, a.lat + (p.lat - a.lat) * k]); if (k < 1) old.raf = requestAnimationFrame(go); }; go(performance.now());
      }
      const svg = marks.current.get(p.id)!.m.getElement().querySelector('svg')!; if (p.kind === 'driver') svg.style.transform = `rotate(${p.heading ?? 0}deg)`;
    }
    marks.current.forEach((x, id) => { if (!seen.has(id)) { cancelAnimationFrame(x.raf); x.m.remove(); marks.current.delete(id); } });
  };
  useEffect(sync, [JSON.stringify(pins)]); useEffect(drawRoutes, [JSON.stringify(routes)]); useEffect(fit, [fitKey]);
  return <div ref={box} className={className} role="region" aria-label={label} />;
}
