import { useState } from 'react'
import { maskSecret } from '../data/appAdmin.js'

/**
 * Masked one-time password with reveal and copy. Used only while the person
 * still must change their password. Reveal is audited by the caller.
 */
export default function OneTimePasswordField({
  value = null,
  canReveal = false,
  onReveal,
  compact = false,
  name = '',
  emptyText = 'Not stored. Reset to issue a new one-time password.',
  revealLabel = 'Reveal',
}) {
  const [revealed, setRevealed] = useState(false)
  const [busy, setBusy] = useState(false)
  const [copied, setCopied] = useState(false)
  const [error, setError] = useState(null)
  const hasValue = Boolean(value)

  async function reveal() {
    if (!canReveal || busy) return
    if (hasValue) {
      setRevealed((open) => !open)
      return
    }
    if (!onReveal) return
    setBusy(true)
    setError(null)
    try {
      await onReveal()
      setRevealed(true)
    } catch (err) {
      setError(err?.message || 'The password could not be revealed.')
    } finally {
      setBusy(false)
    }
  }

  async function copy() {
    const secret = value
    if (!secret) return
    try {
      await navigator.clipboard.writeText(secret)
      setCopied(true)
      window.setTimeout(() => setCopied(false), 1600)
    } catch {
      setError('Copy is not available in this browser.')
    }
  }

  const who = name ? ` for ${name}` : ''
  const revealText = busy ? 'Revealing…' : revealed && hasValue ? 'Hide' : revealLabel
  const revealTitle = busy ? 'Revealing…' : revealed && hasValue ? `Hide one-time password${who}` : `Reveal one-time password${who}`
  const display = hasValue && revealed ? value : (hasValue || canReveal ? maskSecret(value || 'xxxxxxxx') : '—')

  if (compact) {
    return (
      <div>
        <div className="table-actions">
          <span className="font-monospace" aria-label="One-time password">{display}</span>
          {canReveal && (
            <span className="table-action" title={revealTitle}>
              <button
                type="button"
                className="btn btn-sm btn-outline-secondary btn-icon"
                onClick={reveal}
                disabled={busy}
                aria-pressed={revealed && hasValue}
                aria-label={revealTitle}
              >
                <i className={`bi ${revealed && hasValue ? 'bi-eye-slash' : 'bi-eye'}`} aria-hidden="true" />
              </button>
            </span>
          )}
          {hasValue && revealed && (
            <span className="table-action" title={copied ? 'Copied' : `Copy one-time password${who}`}>
              <button
                type="button"
                className="btn btn-sm btn-outline-secondary btn-icon"
                onClick={copy}
                aria-label={copied ? 'Copied' : `Copy one-time password${who}`}
              >
                <i className={`bi ${copied ? 'bi-clipboard-check' : 'bi-clipboard'}`} aria-hidden="true" />
              </button>
            </span>
          )}
        </div>
        {error && <p className="form-text text-danger mb-0">{error}</p>}
      </div>
    )
  }

  return (
    <div>
      <div className="input-group">
        <input
          className="form-control font-monospace"
          readOnly
          value={hasValue && revealed ? value : (hasValue || canReveal ? maskSecret(value || 'xxxxxxxx') : '—')}
          aria-label="One-time password"
          type="text"
        />
        {canReveal && (
          <button type="button" className="btn btn-outline-secondary" onClick={reveal} disabled={busy} aria-pressed={revealed}>
            <i className={`bi ${revealed && hasValue ? 'bi-eye-slash' : 'bi-eye'}`} aria-hidden="true" />
            {busy ? ' Revealing…' : revealed && hasValue ? ' Hide' : ` ${revealLabel}`}
          </button>
        )}
        {hasValue && revealed && (
          <button type="button" className="btn btn-outline-secondary" onClick={copy}>
            <i className="bi bi-clipboard" aria-hidden="true" />
            {copied ? ' Copied' : ' Copy'}
          </button>
        )}
      </div>
      {error && <p className="form-text text-danger mb-0">{error}</p>}
      {!hasValue && !canReveal && <p className="form-text mb-0">{emptyText}</p>}
    </div>
  )
}
