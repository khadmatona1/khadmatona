/**
 * Which business this deployment runs. The same code serves two apps:
 * - "khadmatona" (default): the real-estate site + its back office.
 * - "ecomzadi": ECOMZADI's e-commerce CRM only (WhatsApp, orders, shop bot),
 *   on its own domain, database and logins. Set NEXT_PUBLIC_EDITION=ecomzadi
 *   at build time.
 */
export const EDITION: "khadmatona" | "ecomzadi" = process.env.NEXT_PUBLIC_EDITION === "ecomzadi" ? "ecomzadi" : "khadmatona";

export const IS_SHOP_EDITION = EDITION === "ecomzadi";

export const EDITION_NAME = IS_SHOP_EDITION ? "ECOMZADI" : "Khadmatona";

/** Where a signed-in user lands in the ECOMZADI CRM. */
export const SHOP_HOME = "/dashboard/orders";
