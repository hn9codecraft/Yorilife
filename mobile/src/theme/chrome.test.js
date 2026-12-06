import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { headerIconName, parentRouteName, screenFromSegments } from './headerIcon.js'

describe('screen header', () => {
  it('picks an icon from the route, including nested team and notice screens', () => {
    assert.equal(headerIconName('index', '(tabs)'), 'house-door')
    assert.equal(headerIconName('entry'), 'clipboard-check')
    assert.equal(headerIconName('notifications'), 'bell')
    assert.equal(headerIconName('index', 'team'), 'people')
    assert.equal(headerIconName('[id]', 'team'), 'person')
    assert.equal(headerIconName('[id]', 'announcement'), 'megaphone')
    assert.equal(headerIconName('index', 'bonus'), 'bar-chart-line')
    assert.equal(headerIconName('[employeeId]', 'bonus'), 'bar-chart-line')
    const bonus = screenFromSegments(['(tabs)', 'bonus', '[employeeId]'])
    assert.deepEqual(bonus, { routeName: '[employeeId]', parentName: 'bonus' })
  })

  it('maps the bare (tabs) group (Home) to the home icon, never a blank circle', () => {
    const home = screenFromSegments(['(tabs)'])
    assert.deepEqual(home, { routeName: 'index', parentName: '' })
    assert.equal(headerIconName(home.routeName, home.parentName), 'house-door')
    assert.equal(headerIconName('(tabs)'), 'house-door')
    const profile = screenFromSegments(['(tabs)', 'profile'])
    assert.equal(headerIconName(profile.routeName, profile.parentName), 'person')
    const member = screenFromSegments(['(tabs)', 'team', '[id]'])
    assert.equal(headerIconName(member.routeName, member.parentName), 'person')
    const notice = screenFromSegments(['(tabs)', 'announcement'])
    assert.equal(headerIconName(notice.routeName, notice.parentName), 'megaphone')
    for (const name of ['index', 'entry', 'profile', 'notifications', 'team', 'announcement', 'language']) {
      assert.notEqual(headerIconName(name), 'ellipse-outline')
    }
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
