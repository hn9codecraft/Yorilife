import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { ERP_ICONS, glyphFor } from './iconMap.js'
import { headerIconName, screenFromSegments } from './headerIcon.js'

describe('ERP icon map', () => {
  it('uses the Bootstrap Icons the ERP uses for the same concept', () => {
    assert.equal(ERP_ICONS.home, 'house-door')
    assert.equal(ERP_ICONS.entry, 'clipboard-check')
    assert.equal(ERP_ICONS.team, 'people')
    assert.equal(ERP_ICONS.announcement, 'megaphone')
    assert.equal(ERP_ICONS.profile, 'person')
    assert.equal(ERP_ICONS.notifications, 'bell')
    assert.equal(ERP_ICONS.stockists, 'shop')
    assert.equal(ERP_ICONS.employees, 'people')
    assert.equal(ERP_ICONS.photoEdit, 'pencil')
    assert.equal(ERP_ICONS.takePhoto, 'camera')
    assert.equal(ERP_ICONS.uploadPhoto, 'image')
    assert.equal(ERP_ICONS.secQty, 'box-seam')
    assert.equal(ERP_ICONS.closingStock, 'archive')
    assert.equal(ERP_ICONS.bonus, 'bar-chart-line')
    assert.equal(glyphFor('home'), 'house-door')
    assert.equal(glyphFor('speedometer2'), 'speedometer2')
  })

  it('maps every screen header and the Home tab to those glyphs, never a blank circle', () => {
    const home = screenFromSegments(['(tabs)'])
    assert.equal(headerIconName(home.routeName, home.parentName), 'house-door')
    assert.equal(headerIconName('entry'), 'clipboard-check')
    assert.equal(headerIconName('profile'), 'person')
    assert.equal(headerIconName('notifications'), 'bell')
    assert.equal(headerIconName('index', 'team'), 'people')
    assert.equal(headerIconName('[id]', 'team'), 'person')
    assert.equal(headerIconName('[id]', 'announcement'), 'megaphone')
    assert.notEqual(headerIconName('index'), 'ellipse-outline')
  })
})
