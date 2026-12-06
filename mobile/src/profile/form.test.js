import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { changedFields, designationFullName, formFromProfile, isPushEnabled, profileHeading, withPreference } from './form.js'

const profile = { name: 'Kiran Patel', firstName: 'Kiran', lastName: 'Patel', phone: '900', email: 'k@example.test', employeeCode: 'ABM-YE26', designation: 'ABM', designationName: 'Area Business Manager' }

describe('profile helpers', () => {
  it('shows the employee code beside the name and the full designation below', () => {
    assert.deepEqual(profileHeading(profile), { name: 'Kiran Patel', code: 'ABM-YE26', title: 'Kiran Patel (ABM-YE26)', subtitle: 'Area Business Manager' })
    assert.equal(profileHeading({ name: 'Meera Shah' }).title, 'Meera Shah')
    assert.equal(profileHeading(null, 'Fallback').title, 'Fallback')
    assert.equal(profileHeading({ name: 'Harsh Desai', employeeCode: 'YL-BO-101', designation: 'BO' }).subtitle, 'BO')
    assert.equal(designationFullName({ designation: 'BO', designationName: 'Business Officer' }), 'Business Officer')
  })

  it('keeps the form editable with the waiting request values filled in', () => {
    assert.deepEqual(formFromProfile(profile, null), { firstName: 'Kiran', lastName: 'Patel', phone: '900', email: 'k@example.test' })
    const form = formFromProfile(profile, { fields: { phone: '987' } })
    assert.equal(form.phone, '987')
    assert.equal(form.firstName, 'Kiran')
  })

  it('sends only the fields that differ from the ERP record', () => {
    assert.deepEqual(changedFields({ firstName: 'Kiran', lastName: 'Patel', phone: '987', email: 'k@example.test' }, profile), { phone: '987' })
    assert.deepEqual(changedFields(formFromProfile(profile, null), profile), {})
  })

  it('toggles a push category even when the list has not loaded it yet', () => {
    const rows = [{ category: 'entries', pushEnabled: true }]
    assert.equal(isPushEnabled(withPreference(rows, 'entries', false), 'entries'), false)
    assert.equal(isPushEnabled(withPreference(rows, 'account', false), 'account'), false)
    assert.equal(isPushEnabled([], 'account'), true)
    assert.equal(withPreference(rows, 'entries', false).length, 1)
  })
})
