import { useCallback, useEffect, useState } from 'react'
import PageShell from '../../components/PageShell.jsx'
import SegmentedControl from '../../components/SegmentedControl.jsx'
import useUrlFilters from '../../hooks/useUrlFilters.js'
import { useRefreshOnFocus } from '../../hooks/useRefreshOnFocus.js'
import { REQUEST_TYPES, fetchProfileRequests, fetchResetRequests, requestTypeOf } from '../../data/appAdmin.js'
import ProfileRequestsPanel from './ProfileRequestsPage.jsx'
import PasswordResetsPanel from './PasswordResetsPage.jsx'

// ?type=profile (default) or ?type=password, so notifications and old URLs open the right tab.
const DEFAULTS = { type: 'profile' }

/**
 * App Administration > App Requests: profile change requests and app password
 * reset requests on one page. Each type keeps its own status filter, columns,
 * actions and dialogs. The switch shows the pending count of each type.
 */
export default function AppRequestsPage() {
  const [filters, setFilter] = useUrlFilters(DEFAULTS)
  const type = requestTypeOf(filters.type)
  const [pending, setPending] = useState({ profile: undefined, password: undefined })

  const loadCounts = useCallback(() => {
    Promise.allSettled([fetchProfileRequests('pending'), fetchResetRequests('pending')]).then(([profile, password]) => {
      setPending({
        profile: profile.status === 'fulfilled' ? (profile.value.requests ?? []).length : undefined,
        password: password.status === 'fulfilled' ? (password.value.requests ?? []).length : undefined,
      })
    })
  }, [])

  useEffect(() => { loadCounts() }, [loadCounts])
  useRefreshOnFocus(loadCounts)

  const typeControl = (
    <div className="card-body border-bottom overflow-auto">
      <SegmentedControl
        label="Request type"
        value={type}
        onChange={(value) => setFilter('type', value)}
        options={REQUEST_TYPES.map((option) => ({ ...option, count: pending[option.value] }))}
      />
    </div>
  )

  return (
    <PageShell>
      {type === 'password'
        ? <PasswordResetsPanel key="password" typeControl={typeControl} onChanged={loadCounts} />
        : <ProfileRequestsPanel key="profile" typeControl={typeControl} onChanged={loadCounts} />}
    </PageShell>
  )
}
