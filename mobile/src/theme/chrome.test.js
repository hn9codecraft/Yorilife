import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { headerIconName, parentRouteName } from './headerIcon.js'

describe('screen header', () => {
  it('picks an icon from the route, including nested team and notice screens', () => {
    assert.equal(headerIconName('index', '(tabs)'), 'home-outline')
    assert.equal(headerIconName('entry'), 'create-outline')
    assert.equal(headerIconName('notifications'), 'notifications-outline')
    assert.equal(headerIconName('index', 'team'), 'people-outline')
    assert.equal(headerIconName('[id]', 'team'), 'person-outline')
    assert.equal(headerIconName('[id]', 'announcement'), 'megaphone-outline')
  })

  it('reads the parent route that is currently focused', () => {
    const navigation = {
      getParent: () => ({
        getState: () => ({ index: 1, routes: [{ name: 'index' }, { name: 'team' }] }),
      }),
    }
    assert.equal(parentRouteName(navigation), 'team')
    assert.equal(parentRouteName(null), '')
  })
})
