const EVENT_KEYS = {
  submitted: 'team.historySubmitted',
  approved: 'team.historyApproved',
  rejected: 'team.historyRejected',
  comment: 'team.historyComment',
}

const ROLE_KEYS = {
  employee: 'team.historyRoleEmployee',
  manager: 'team.historyRoleManager',
  super_admin: 'team.historyRoleSuperAdmin',
}

/**
 * Turns the `history` the API sends for one product (oldest first) into rows the read-only
 * pop-up can draw. Unknown kinds are skipped; the order is kept as the server sent it.
 */
export function historyRows(history) {
  if (!Array.isArray(history)) return []
  return history
    .filter((line) => line && EVENT_KEYS[line.kind])
    .map((line, index) => ({
      key: `${line.kind}-${line.at ?? 'x'}-${index}`,
      kind: line.kind,
      eventKey: line.kind === 'submitted' && line.isResubmission ? 'team.historyResubmitted' : EVENT_KEYS[line.kind],
      roleKey: ROLE_KEYS[line.actorRole] ?? null,
      actorName: line.actorName ? String(line.actorName) : '',
      at: line.at ?? null,
      note: line.note ? String(line.note) : '',
      noteIsReason: line.kind === 'rejected',
    }))
}
