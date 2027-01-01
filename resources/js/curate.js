// Choosing photos for an album: the rules the review page applies as its
// owner taps. Plain functions over the page's own list, so they can be tested.

// How many highlights make someone well represented.
const WANT = { honoree: 3, host: 1, uploader: 1 }

const reasons = {
    private: 'Might be private',
    blurry: 'Blurry',
    eyes_closed: 'Eyes closed',
    accidental: 'Taken by accident',
    bad_framing: 'Framing is off',
    blocked: 'Something’s in the way',
    too_dark_or_bright: 'Too dark or too bright',
    awkward_expression: 'Caught mid-expression',
}

// Why a photo was left out, in a few words.
export function reasonFor(photo) {
    if (photo.better) return 'Nearly the same as one you’re keeping'
    const issue = Object.keys(reasons).find((k) => photo.issues?.includes(k))
    return issue ? reasons[issue] : 'Others tell it better'
}

// How well each key person is represented: photos they're tagged in, and highlights among them.
export function presence(photos, person) {
    const tagged = photos.filter((p) => p.people.includes(person.id))
    return { tagged: tagged.length, highlights: tagged.filter((p) => p.pick === 'highlight').length, want: WANT[person.role] ?? 1 }
}

// Makes sure a person is among the highlights, promoting the best photos they
// are tagged in. One that was left out is only brought back when nothing else
// shows them. Changes the photos in place and returns the ones it promoted.
export function represent(photos, person) {
    const { highlights, want } = presence(photos, person)
    const best = (list) => list.sort((a, b) => (b.score ?? 0) - (a.score ?? 0))
    const tagged = photos.filter((p) => p.people.includes(person.id) && p.kind !== 'video')
    let pool = best(tagged.filter((p) => p.pick === 'album'))
    if (!pool.length && !highlights) pool = best(tagged.filter((p) => p.pick === 'out' && !p.issues?.includes('private'))).slice(0, 1)
    const promoted = pool.slice(0, Math.max(0, want - highlights))
    promoted.forEach((p) => { p.pick = 'highlight' })
    return promoted
}

// The other takes of the same shot, best one included, in the order taken.
export function takes(photos, photo) {
    const best = photo.better ?? photo.id
    return photos.filter((p) => p.id === best || p.better === best)
}

// Uses another take of the same shot in place of the one picked.
export function swapTake(photos, chosen) {
    const all = takes(photos, chosen)
    const current = all.find((p) => p.id === (chosen.better ?? chosen.id))
    if (!current || current.id === chosen.id) return
    const pick = current.pick === 'out' ? 'album' : current.pick
    all.forEach((p) => { p.better = p.id === chosen.id ? null : chosen.id; if (p.id !== chosen.id) p.pick = 'out' })
    chosen.pick = pick
    chosen.moment = current.moment
}

// Runs a job over a list, a few at a time. Never rejects; returns what failed.
export async function inParallel(items, width, job) {
    const queue = [...items]
    const failed = []
    await Promise.all(Array.from({ length: Math.min(width, queue.length) }, async () => {
        while (queue.length) {
            const item = queue.shift()
            try { await job(item) } catch (error) { failed.push({ item, error }) }
        }
    }))
    return failed
}
