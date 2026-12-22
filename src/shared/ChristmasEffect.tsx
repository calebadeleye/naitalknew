import React, { useEffect, useRef, useState } from "react";
import { CHRISTMAS_OFF_KEY } from "./christmas";

/*
 * The Christmas look for the public site: a string of twinkling lights along
 * the very top, gently falling snow, and a small button so any visitor can
 * switch it off (remembered in this browser). It never takes clicks, stops
 * animating for visitors who ask their device for reduced motion, and pauses
 * while the tab is hidden. Mounted only in season (see christmas.ts).
 */

const BULB_COLOURS = ["#ef4444", "#fbbf24", "#22c55e", "#38bdf8", "#e879f9"];

function readOff(): boolean {
  try {
    return window.localStorage.getItem(CHRISTMAS_OFF_KEY) === "1";
  } catch {
    return false;
  }
}

function writeOff(off: boolean) {
  try {
    if (off) window.localStorage.setItem(CHRISTMAS_OFF_KEY, "1");
    else window.localStorage.removeItem(CHRISTMAS_OFF_KEY);
  } catch {
    // Storage can be blocked; the choice then lasts only for this page view.
  }
}

type Flake = { x: number; y: number; r: number; speed: number; drift: number; phase: number };

function Snow() {
  const canvasRef = useRef<HTMLCanvasElement>(null);

  useEffect(() => {
    const canvas = canvasRef.current;
    const ctx = canvas?.getContext("2d");
    if (!canvas || !ctx) return undefined;

    let width = 0;
    let height = 0;
    let flakes: Flake[] = [];
    let frame = 0;
    let running = true;

    const makeFlake = (spread: boolean): Flake => ({
      x: Math.random() * width,
      y: spread ? Math.random() * height : -10,
      r: 1 + Math.random() * 2.6,
      speed: 0.35 + Math.random() * 0.9,
      drift: 0.3 + Math.random() * 0.7,
      phase: Math.random() * Math.PI * 2,
    });

    const resize = () => {
      width = canvas.width = window.innerWidth;
      height = canvas.height = window.innerHeight;
      // Fewer flakes on small screens keeps phones smooth.
      const count = Math.min(90, Math.round(width / 16));
      flakes = Array.from({ length: count }, () => makeFlake(true));
    };

    const draw = (time: number) => {
      if (!running) return;
      ctx.clearRect(0, 0, width, height);
      ctx.fillStyle = "rgba(255,255,255,0.85)";
      for (const flake of flakes) {
        flake.y += flake.speed;
        flake.x += Math.sin(time / 1500 + flake.phase) * flake.drift * 0.5;
        if (flake.y > height + 10) Object.assign(flake, makeFlake(false), { x: Math.random() * width });
        ctx.beginPath();
        ctx.arc(flake.x, flake.y, flake.r, 0, Math.PI * 2);
        ctx.fill();
      }
      frame = window.requestAnimationFrame(draw);
    };

    const onVisibility = () => {
      if (document.hidden) {
        running = false;
        window.cancelAnimationFrame(frame);
      } else if (!running) {
        running = true;
        frame = window.requestAnimationFrame(draw);
      }
    };

    resize();
    frame = window.requestAnimationFrame(draw);
    window.addEventListener("resize", resize);
    document.addEventListener("visibilitychange", onVisibility);
    return () => {
      running = false;
      window.cancelAnimationFrame(frame);
      window.removeEventListener("resize", resize);
      document.removeEventListener("visibilitychange", onVisibility);
    };
  }, []);

  return <canvas ref={canvasRef} aria-hidden="true" className="pointer-events-none fixed inset-0 z-[55] h-full w-full" />;
}

function Lights({ animate }: { animate: boolean }) {
  return (
    <div aria-hidden="true" className="xmas-lights pointer-events-none fixed inset-x-0 top-0 z-[60] flex h-4 justify-between overflow-hidden px-1">
      {Array.from({ length: 48 }, (_, index) => (
        <span
          key={index}
          className={`xmas-bulb ${index % 2 ? "hidden sm:block" : ""} ${animate ? "xmas-bulb-twinkle" : ""}`}
          style={{ ["--bulb" as string]: BULB_COLOURS[index % BULB_COLOURS.length], animationDelay: `${(index % 7) * 0.35}s` }}
        />
      ))}
    </div>
  );
}

export default function ChristmasEffect() {
  const [off, setOff] = useState(readOff);
  const [reduced, setReduced] = useState(false);

  useEffect(() => {
    const query = window.matchMedia?.("(prefers-reduced-motion: reduce)");
    if (!query) return undefined;
    setReduced(query.matches);
    const onChange = () => setReduced(query.matches);
    query.addEventListener?.("change", onChange);
    return () => query.removeEventListener?.("change", onChange);
  }, []);

  const toggle = () => {
    setOff((current) => {
      writeOff(!current);
      return !current;
    });
  };

  return (
    <>
      {!off && <Lights animate={!reduced} />}
      {!off && !reduced && <Snow />}
      <button
        type="button"
        onClick={toggle}
        aria-pressed={!off}
        aria-label={off ? "Turn the Christmas decorations on" : "Turn the Christmas decorations off"}
        title={off ? "Merry Christmas! Turn the decorations on" : "Merry Christmas! Turn the decorations off"}
        className="fixed bottom-4 left-4 z-[70] flex h-11 w-11 items-center justify-center rounded-full border border-white/20 bg-black/55 text-lg shadow-lg backdrop-blur transition hover:border-primary/60 active:scale-95"
      >
        <span aria-hidden="true">{off ? "🎄" : "❄️"}</span>
      </button>
    </>
  );
}
