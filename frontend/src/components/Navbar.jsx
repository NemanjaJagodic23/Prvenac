import { useNavigate } from 'react-router-dom'

export default function Navbar({ title, backTo, actions }) {
  const navigate = useNavigate()

  return (
    <div className="flex items-center justify-between py-5">
      {backTo ? (
        <button
          onClick={() => navigate(backTo)}
          className="flex items-center gap-1.5 text-sm text-gray-400 hover:text-gray-700 transition-colors"
        >
          ← {title}
        </button>
      ) : (
        <span className="text-sm text-gray-400">{title}</span>
      )}
      {actions && <div className="flex items-center gap-3">{actions}</div>}
    </div>
  )
}
