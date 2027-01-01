import test from 'node:test'
import assert from 'node:assert/strict'
import { inParallel, presence, reasonFor, represent, swapTake, takes } from './curate.js'

const photo = (id, extra = {}) => ({ id, kind: 'photo', pick: 'album', score: 5, issues: [], people: [], better: null, moment: 'c1', ...extra })

test('the guest of honor gets three highlights, best ones first', () => {
    const photos = [photo(1, { people: [7], score: 4 }), photo(2, { people: [7], score: 9 }), photo(3, { people: [7], score: 6 }), photo(4, { people: [7], score: 7 }), photo(5)]
    represent(photos, { id: 7, role: 'honoree' })
    assert.deepEqual(photos.filter((p) => p.pick === 'highlight').map((p) => p.id), [2, 3, 4])
})

test('the host gets one, and a second pass changes nothing', () => {
    const photos = [photo(1, { people: [3] }), photo(2, { people: [3], score: 8 })]
    represent(photos, { id: 3, role: 'host' })
    assert.deepEqual(represent(photos, { id: 3, role: 'host' }), [])
    assert.deepEqual(presence(photos, { id: 3, role: 'host' }), { tagged: 2, highlights: 1, want: 1 })
})

test('a left-out photo comes back only when it is the only one of them, and never a private one', () => {
    const only = [photo(1, { people: [3], pick: 'out' })]
    represent(only, { id: 3, role: 'uploader' })
    assert.equal(only[0].pick, 'highlight')
    const hidden = [photo(1, { people: [3], pick: 'out', issues: ['private'] })]
    represent(hidden, { id: 3, role: 'uploader' })
    assert.equal(hidden[0].pick, 'out')
    const other = [photo(1, { people: [3], pick: 'out', score: 9 }), photo(2, { people: [3] })]
    represent(other, { id: 3, role: 'uploader' })
    assert.deepEqual(other.map((p) => p.pick), ['out', 'highlight'])
})

test('another take of the same shot can stand in for the one picked', () => {
    const photos = [photo(1, { better: 2, pick: 'out' }), photo(2, { pick: 'highlight', moment: 'n0' }), photo(3, { better: 2, pick: 'out' }), photo(4)]
    swapTake(photos, photos[2])
    assert.deepEqual(photos.map((p) => p.pick), ['out', 'out', 'highlight', 'album'])
    assert.equal(photos[2].moment, 'n0')
    assert.deepEqual(takes(photos, photos[0]).map((p) => p.id), [1, 2, 3])
})

test('says why a photo was left out', () => {
    assert.equal(reasonFor(photo(1, { better: 2, issues: ['blurry'] })), 'Nearly the same as one you’re keeping')
    assert.equal(reasonFor(photo(1, { issues: ['blurry', 'eyes_closed'] })), 'Blurry')
    assert.equal(reasonFor(photo(1)), 'Others tell it better')
})

test('keeps going past a failure and reports it', async () => {
    const done = []
    const failed = await inParallel([1, 2, 3, 4], 2, async (n) => { if (n === 2) throw new Error('no'); done.push(n) })
    assert.deepEqual(done.sort(), [1, 3, 4])
    assert.deepEqual(failed.map((f) => f.item), [2])
})
