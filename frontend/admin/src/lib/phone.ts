/**
 * Written with a "+" country code (any country), the number must total 12
 * digits; written locally with no country code instead, it must total 10
 * digits.
 */
export function isValidPhoneNumber(value: string): boolean {
  const hasCountryCode = value.trim().startsWith("+");
  const digits = value.replace(/\D/g, "");
  return hasCountryCode ? digits.length === 12 : digits.length === 10;
}

/** Digits only, with a local "0" trunk prefix turned into Morocco's 212. */
export function whatsappDigits(value: string): string {
  const digits = value.replace(/\D/g, "");
  return digits.startsWith("0") ? `212${digits.slice(1)}` : digits;
}
