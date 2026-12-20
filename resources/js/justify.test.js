import test from 'node:test'
import assert from 'node:assert/strict'
import { justify } from './justify.js'

test('rows fill the width at one height per row, with no cropping', () => {
    const items = [{ w: 1600, h: 1200 }, { w: 800, h: 1200 }, { w: 2000, h: 1000 }, { w: 1200, h: 1200 }, { w: 1200, h: 900 }]
    const rows = justify(items, 1000, 220, 4)
    for (const row of rows.filter((r) => !r.last)) {
        const used = row.tiles.reduce((sum, t) => sum + t.width, 0) + 4 * (row.tiles.length - 1)
        assert.ok(Math.abs(used - 1000) < 0.5)
        assert.ok(row.height <= 220)
    }
    assert.equal(rows.flatMap((r) => r.tiles).length, items.length)
})

test('a short last row keeps the target height instead of blowing up', () => {
    const rows = justify([{ w: 1000, h: 1000 }], 1000, 220)
    assert.equal(rows[0].height, 220)
})
