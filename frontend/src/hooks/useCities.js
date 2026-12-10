import { useEffect, useState } from 'react'

let cached = null
let pending = null

async function fetchCities() {
  if (cached) return cached
  if (pending) return pending
  pending = fetch('/api/cities')
    .then(r => r.json())
    .then(d => {
      cached = d.cities || []
      pending = null
      return cached
    })
    .catch(() => {
      pending = null
      return []
    })
  return pending
}

export function useCities() {
  const [cities, setCities] = useState(cached || [])

  useEffect(() => {
    if (cached) {
      setCities(cached)
      return
    }
    let active = true
    fetchCities().then(c => {
      if (active) setCities(c)
    })
    return () => { active = false }
  }, [])

  return cities
}
