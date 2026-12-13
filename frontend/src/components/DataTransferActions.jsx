import { useState } from 'react'
import { Link } from 'react-router'
import usePermission from '../data/usePermission.js'
import { apiPostDownload } from '../api/client.js'
import { dataTransfersPath } from '../data/dataTransfers.js'

/**
 * Quick Import CSV / Export CSV buttons shown in PageShell actions for
 * Super Admin and Admin users (permission: data_transfers.manage).
 *
 * - Import CSV opens the Import & Export page pre-selected to this module.
 * - Export CSV downloads directly from POST /api/data-transfers/export/{module}
 *   so every export is logged and saved in Import & Export History.
 */
export default function DataTransferActions({ module, filters = null, exportDisabled = false }) {
  const canTransfer = usePermission('data_transfers.manage')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)

  if (!canTransfer) return null

  const importHref = dataTransfersPath({
    tab: 'import',
    module,
    financialYear: filters?.financialYear || '',
    month: filters?.month || '',
  })

  async function handleExport() {
    if (busy || exportDisabled) return
    setBusy(true)
    setError(null)
    try {
      await apiPostDownload(
        `/api/data-transfers/export/${encodeURIComponent(module)}`,
        filters || {},
        `${module}-export.csv`,
      )
    } catch (err) {
      setError(err.message || 'Could not export CSV.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      <Link to={importHref} className="btn btn-outline-secondary">
        <i className="bi bi-upload" aria-hidden="true" /> Import CSV
      </Link>
      <button
        type="button"
        className="btn btn-outline-secondary"
        onClick={handleExport}
        disabled={busy || exportDisabled}
        aria-busy={busy || undefined}
        title={error || 'Export CSV and save to Import & Export History'}
      >
        {busy
          ? <span className="spinner-border spinner-border-sm" aria-hidden="true" />
          : <i className="bi bi-download" aria-hidden="true" />}{' '}
        {busy ? 'Exporting…' : 'Export CSV'}
      </button>
      {error && (
        <span className="small text-danger align-self-center" role="alert">
          {error}
        </span>
      )}
    </>
  )
}
