"use client";

import { useEffect, useState } from "react";

/** Mobile "order" bar, hidden while the order form itself is on screen. */
export function StickyOrderCta({ label }: { label: string }) {
  const [hidden, setHidden] = useState(false);
  useEffect(() => {
    const target = document.getElementById("commander");
    if (!target || !("IntersectionObserver" in window)) return;
    const io = new IntersectionObserver(([e]) => setHidden(e.isIntersecting), { threshold: 0.05 });
    io.observe(target);
    return () => io.disconnect();
  }, []);
  return (
    <a href="#commander" aria-hidden={hidden} tabIndex={hidden ? -1 : 0}
      className={`fixed inset-x-3 bottom-3 z-40 rounded-2xl bg-gradient-to-l from-[#2E6B45] to-[#1F5133] py-3.5 text-center text-lg font-extrabold text-white shadow-xl transition-all duration-300 md:hidden ${hidden ? "pointer-events-none translate-y-24 opacity-0" : ""}`}>
      {label}
    </a>
  );
}
