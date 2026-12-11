// Logo komponente — koriste hand-crafted SVG path-eve za ns monogram.

// Inline simbol (ns monogram + zlatni tittle) — koristi se kao mali brendiran "mark" pored teksta.
// `tone`: 'dark' (plavi gradijent) ili 'light' (belo na obojenoj pozadini).
export function LogoMark({ size = 28, tone = 'dark', className = '' }) {
  const letterFill = tone === 'light' ? 'white' : 'url(#mark-letter-grad)'
  return (
    <svg
      width={size}
      height={size}
      viewBox="0 0 440 280"
      className={className}
      aria-hidden="true"
    >
      <defs>
        {tone === 'dark' && (
          <linearGradient id="mark-letter-grad" x1="0%" y1="0%" x2="0%" y2="100%">
            <stop offset="0%" stopColor="#3B82F6" />
            <stop offset="100%" stopColor="#1E3A8A" />
          </linearGradient>
        )}
        <linearGradient id="mark-gold-grad" x1="0%" y1="0%" x2="0%" y2="100%">
          <stop offset="0%" stopColor="#FBBF24" />
          <stop offset="100%" stopColor="#D97706" />
        </linearGradient>
      </defs>

      <g transform="translate(0 40)">
        {/* "n" */}
        <path
          d="M 0 220
             L 0 100
             C 0 32, 60 0, 100 0
             C 140 0, 200 32, 200 100
             L 200 220
             L 140 220
             L 140 112
             C 140 76, 122 52, 100 52
             C 78 52, 60 76, 60 112
             L 60 220
             Z"
          fill={letterFill}
        />

        {/* "s" */}
        <path
          d="M 357 52
             C 357 20, 326 0, 286 0
             C 232 0, 213 28, 213 58
             C 213 96, 248 112, 290 112
             C 326 112, 353 130, 353 162
             C 353 200, 322 220, 282 220
             C 252 220, 226 210, 218 192"
          stroke={letterFill}
          strokeWidth="54"
          strokeLinecap="round"
          fill="none"
        />

        {/* Zlatni tittle iznad n */}
        <circle cx="100" cy="-20" r="14" fill="url(#mark-gold-grad)" />
      </g>
    </svg>
  )
}

// Wordmark + simbol — za header-e.
// textClassName: klase za tekst "nađi salu.rs" (podrazumevano vidljiv); npr. 'hidden sm:inline-flex'
export default function Logo({ size = 'md', tone = 'dark', className = '', textClassName = 'inline-flex' }) {
  const sizes = {
    sm: { mark: 28, text: 'text-sm',   rs: 'text-[9px]'  },
    md: { mark: 34, text: 'text-base', rs: 'text-[10px]' },
    lg: { mark: 44, text: 'text-xl',   rs: 'text-xs'     },
  }
  const s = sizes[size] || sizes.md

  const textCls = tone === 'light' ? 'text-white' : 'text-gray-900'
  const rsCls   = tone === 'light' ? 'text-blue-200' : 'text-blue-600'

  return (
    <span className={`inline-flex items-center gap-2 ${className}`}>
      <LogoMark size={s.mark} tone={tone} />
      <span className={`${textClassName} items-baseline gap-0.5`}>
        <span className={`font-extrabold tracking-tight ${s.text} ${textCls}`}>nađi salu</span>
        <span className={`font-semibold ${s.rs} ${rsCls}`}>.rs</span>
      </span>
    </span>
  )
}
