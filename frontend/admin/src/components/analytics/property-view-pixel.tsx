"use client";

import { useEffect } from "react";
import { reportPropertyView } from "@/lib/analytics/ad-pixels";

/** Sends ViewContent to Meta / TikTok once the pixels are up (they load after the page). */
export function PropertyViewPixel({ id, title, price }: { id: number; title: string; price?: number | null }) {
  useEffect(() => {
    let tries = 0;
    const timer = window.setInterval(() => {
      tries += 1;
      if (typeof window.fbq === "function" || window.ttq || tries >= 8) {
        window.clearInterval(timer);
        reportPropertyView({ id, title, price });
      }
    }, 750);
    return () => window.clearInterval(timer);
  }, [id, title, price]);

  return null;
}
