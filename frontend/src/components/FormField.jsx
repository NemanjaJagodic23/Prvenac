// error can be a string or an array of messages (Laravel returns an array per field) — all are shown
export default function FormField({ label, error, hint, children }) {
  const messages = (Array.isArray(error) ? error : [error]).filter(Boolean)
  return (
    <div>
      {label && (
        <label className="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">{label}</label>
      )}
      {children}
      {hint && messages.length === 0 && <p className="mt-1 text-xs text-gray-400">{hint}</p>}
      {messages.map((msg, i) => (
        <p key={i} className="mt-1 text-xs text-red-500">{msg}</p>
      ))}
    </div>
  )
}
