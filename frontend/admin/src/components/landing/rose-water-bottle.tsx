/**
 * Vector glass bottle of BIOFERT rose water (no photo yet): a few KB of
 * inline SVG instead of a heavy image, so the landing page stays fast.
 * Replace with a real product photo (compressed .webp) when one exists.
 */
export function RoseWaterBottle({ className }: { className?: string }) {
  return (
    <svg viewBox="0 0 260 440" className={className} role="img" aria-label="قنينة ماء الورد BIOFERT">
      <defs>
        <linearGradient id="rw-glass" x1="0" x2="1">
          <stop offset="0" stopColor="#f9c9d6" stopOpacity="0.95" />
          <stop offset="0.18" stopColor="#fde7ee" stopOpacity="0.75" />
          <stop offset="0.55" stopColor="#f6b6c8" stopOpacity="0.7" />
          <stop offset="1" stopColor="#e88aa6" stopOpacity="0.95" />
        </linearGradient>
        <linearGradient id="rw-liquid" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="#f7a8bf" />
          <stop offset="1" stopColor="#e2577f" />
        </linearGradient>
        <linearGradient id="rw-cap" x1="0" x2="1">
          <stop offset="0" stopColor="#8a6a2c" />
          <stop offset="0.35" stopColor="#f3dc96" />
          <stop offset="0.6" stopColor="#c9a24d" />
          <stop offset="1" stopColor="#7a5a20" />
        </linearGradient>
        <linearGradient id="rw-shine" x1="0" x2="1">
          <stop offset="0" stopColor="#fff" stopOpacity="0" />
          <stop offset="0.5" stopColor="#fff" stopOpacity="0.85" />
          <stop offset="1" stopColor="#fff" stopOpacity="0" />
        </linearGradient>
        <radialGradient id="rw-shadow" cx="0.5" cy="0.5" r="0.5">
          <stop offset="0" stopColor="#7d2443" stopOpacity="0.28" />
          <stop offset="1" stopColor="#7d2443" stopOpacity="0" />
        </radialGradient>
        <clipPath id="rw-body">
          <path d="M98 118 C98 138 52 150 52 196 L52 392 Q52 414 74 414 L186 414 Q208 414 208 392 L208 196 C208 150 162 138 162 118 Z" />
        </clipPath>
      </defs>

      <ellipse cx="130" cy="420" rx="104" ry="14" fill="url(#rw-shadow)" />

      {/* cap + neck */}
      <rect x="92" y="22" width="76" height="62" rx="9" fill="url(#rw-cap)" />
      {[34, 46, 58, 70].map((y) => (
        <rect key={y} x="92" y={y} width="76" height="2" fill="#6b4c16" opacity="0.25" />
      ))}
      <rect x="98" y="82" width="64" height="38" fill="url(#rw-glass)" />

      {/* glass body */}
      <path
        d="M98 118 C98 138 52 150 52 196 L52 392 Q52 414 74 414 L186 414 Q208 414 208 392 L208 196 C208 150 162 138 162 118 Z"
        fill="url(#rw-glass)"
        stroke="#d46f8f"
        strokeOpacity="0.35"
        strokeWidth="2"
      />
      <g clipPath="url(#rw-body)">
        <rect x="40" y="176" width="180" height="250" fill="url(#rw-liquid)" opacity="0.55" />
        <path d="M40 178 Q85 170 130 178 T220 176 L220 186 L40 186 Z" fill="#fff" opacity="0.25" />
        <rect x="64" y="150" width="14" height="250" rx="7" fill="url(#rw-shine)" opacity="0.75" />
        <rect x="186" y="170" width="6" height="220" rx="3" fill="#fff" opacity="0.35" />
      </g>

      {/* label */}
      <rect x="66" y="212" width="128" height="158" rx="10" fill="#fffaf5" stroke="#e7b9c7" />
      <rect x="72" y="218" width="116" height="146" rx="7" fill="none" stroke="#d8a24a" strokeWidth="1.2" />
      <text x="130" y="244" textAnchor="middle" fontFamily="Montserrat, Arial, sans-serif" fontWeight="800" fontSize="17" letterSpacing="3" fill="#0d2b5e">
        BIOFERT
      </text>
      <line x1="94" y1="253" x2="166" y2="253" stroke="#e3366f" strokeWidth="1.5" />
      {/* rose */}
      <g transform="translate(130 282)">
        <path d="M-16 10 Q-22 -6 -6 -12 Q0 -20 8 -12 Q22 -8 16 8 Q8 18 0 16 Q-10 18 -16 10Z" fill="#e3366f" />
        <path d="M-8 4 Q-10 -6 0 -8 Q10 -6 8 4 Q2 10 -8 4Z" fill="#f47aa0" />
        <path d="M-2 -1 Q2 -6 5 -1 Q3 4 -2 2 Q-5 -1 -1 -3" stroke="#a81d4c" strokeWidth="1.3" fill="none" strokeLinecap="round" />
        <path d="M-14 12 Q-26 16 -30 6 Q-20 4 -14 12Z" fill="#4f9b5b" />
        <path d="M14 12 Q26 16 30 6 Q20 4 14 12Z" fill="#4f9b5b" />
      </g>
      <text x="130" y="330" textAnchor="middle" fontFamily="Cairo, Arial, sans-serif" fontWeight="800" fontSize="24" fill="#c2245a">
        ماء الورد
      </text>
      <text x="130" y="352" textAnchor="middle" fontFamily="Montserrat, Arial, sans-serif" fontWeight="600" fontSize="7.5" letterSpacing="0.8" fill="#6b7280">
        EAU DE ROSE · 100% NATURELLE
      </text>
    </svg>
  );
}
