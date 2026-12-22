"use client";

import { usePathname } from "next/navigation";
import type { ReactNode } from "react";

/** Pages opened with a secret link, where a client gives their identity. */
const PRIVATE_PAGES = ["/stay-contract/", "/signer/"];

/**
 * Keeps analytics and advertising pixels off those pages: they report the
 * page address, and here the address itself opens the contract.
 */
export function TrackedPagesOnly({ children }: { children: ReactNode }) {
  const pathname = usePathname();
  return PRIVATE_PAGES.some((page) => pathname?.startsWith(page)) ? null : children;
}
