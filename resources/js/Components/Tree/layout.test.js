import assert from 'node:assert/strict'
import test from 'node:test'

import { TREE, layoutTree, rowLabel } from './layout.js'
import { buildModel } from './model.js'

const person = (id, generation, extra = {}) => ({
    id, name: `Person${id} Millet`, grad_year: 1950 + id, year_label: null, face: null, href: `/p/${id}/family`,
    deceased: false, is_root: id === 1, relation: id === 1 ? 'self' : 'sibling', relation_label: id === 1 ? 'You' : 'Sibling',
    generation, inferred: false, evidence: null, confidence: null, direct: false, ...extra,
})
const graph = (parts) => ({ root: 1, people: [], couples: [], parents: [], siblings: [], placeholders: [], preview: null, ...parts })

const W = TREE.nodeWidth
const H = TREE.nodeHeight
const PITCH = TREE.nodeHeight + TREE.rowGap
const nodeOf = (layout, id) => layout.nodes.find((node) => node.id === id)
const centre = (node) => node.x + node.w / 2
const linksOf = (layout, kind) => layout.links.filter((link) => link.kind === kind)
const fromTrunk = (link) => link.steps.some((step) => step.startsWith('p:parents-of-'))
const ownLinksOf = (layout, kind) => linksOf(layout, kind).filter((link) => !fromTrunk(link))
const trunkOf = (layout) => layout.nodes.filter((node) => String(node.id).startsWith('parents-of-'))

function assertNoOverlap(layout) {
    for (const a of layout.nodes) {
        for (const b of layout.nodes) {
            if (a === b || a.y !== b.y) continue
            assert.ok(a.x + a.w <= b.x || b.x + b.w <= a.x, `${a.id} and ${b.id} overlap in their row`)
        }
    }
}

test('centres a couple’s children under the bar that joins them', () => {
    const layout = layoutTree(graph({
        people: [person(1, 0), person(2, 0), person(3, 1), person(4, 1)],
        couples: [{ a: 1, b: 2, inferred: false }],
        parents: [{ parent: 1, child: 3, inferred: false }, { parent: 1, child: 4, inferred: false }, { parent: 2, child: 4, inferred: false }],
    }))
    const [root, spouse, older, younger] = [1, 2, 3, 4].map((id) => nodeOf(layout, id))

    assert.equal(root.y, spouse.y)
    assert.equal(spouse.x - (root.x + W), TREE.coupleGap)
    assert.equal(older.y, root.y + PITCH)
    assert.equal(younger.x - (older.x + W), TREE.siblingGap)

    const bars = linksOf(layout, 'couple')
    assert.equal(bars.length, 2)
    const barMiddle = bars[0].to.x
    assert.equal(barMiddle, (root.x + W + spouse.x) / 2)
    assert.equal(bars[0].from.y, root.y + H / 2)
    assert.equal(barMiddle, (centre(older) + centre(younger)) / 2)

    const [drop] = ownLinksOf(layout, 'drop')
    assert.deepEqual(drop.from, { x: barMiddle, y: root.y + H / 2 })
    assert.deepEqual(drop.to, { x: barMiddle, y: older.y - TREE.busOffset })
    assert.deepEqual(ownLinksOf(layout, 'child').map((link) => link.to).sort((a, b) => a.x - b.x),
        [{ x: centre(older), y: older.y }, { x: centre(younger), y: younger.y }])
    assert.ok(layout.links.every((link) => link.from.x === link.to.x || link.from.y === link.to.y), 'every line is orthogonal')
})

test('hangs a nephew from a placeholder beside the root, both under the Parents box', () => {
    const layout = layoutTree(graph({
        people: [person(1, 0), person(5, 1, { relation: 'niece_nephew', relation_label: 'Niece or nephew' })],
        parents: [{ parent: 'ph-1', child: 5, inferred: false }],
        placeholders: [{ id: 'ph-1', label: 'Not recorded', line: 'Person5’s parent', generation: 0, children: [5], attach: { kind: 'sibling_of', id: 1 } }],
    }))
    const root = nodeOf(layout, 1)
    const slot = nodeOf(layout, 'ph-1')
    const nephew = nodeOf(layout, 5)
    const [trunk] = trunkOf(layout)

    assert.equal(slot.kind, 'placeholder')
    assert.equal(slot.y, root.y)
    assert.equal(Math.abs(slot.x - root.x), W + TREE.siblingGap)
    assert.equal(nephew.y, root.y + PITCH)
    assert.equal(centre(nephew), centre(slot))

    assert.equal(trunk.y, root.y - PITCH)
    assert.equal(centre(trunk), (centre(root) + centre(slot)) / 2)
    assert.equal(linksOf(layout, 'sibling').length, 0, 'the root’s own siblings hang from the box, not a bare bar')
    assert.ok(layout.links.every((link) => link.dotted), 'every line here touches an unnamed slot')
    assert.equal(linksOf(layout, 'couple').length, 0)
})

test('keeps two families with no line between them apart', () => {
    const layout = layoutTree(graph({
        people: [person(1, 0), person(2, 1), person(10, 0), person(11, 0), person(12, 1), person(13, 1)],
        couples: [{ a: 10, b: 11, inferred: false }],
        parents: [
            { parent: 1, child: 2, inferred: false },
            { parent: 10, child: 12, inferred: false }, { parent: 11, child: 13, inferred: false },
        ],
    }))

    assertNoOverlap(layout)
    const mine = [1, 2].map((id) => nodeOf(layout, id))
    const theirs = [10, 11, 12, 13].map((id) => nodeOf(layout, id))
    const span = (list) => [Math.min(...list.map((node) => node.x)), Math.max(...list.map((node) => node.x + node.w))]
    const [a, b] = [span(mine), span(theirs)]
    assert.ok(a[1] + TREE.forestGap <= b[0] || b[1] + TREE.forestGap <= a[0], 'the families sit side by side with a gap')
    assert.ok(layout.nodes.every((node) => node.x >= TREE.padding + TREE.gutter && node.x + node.w <= layout.width - TREE.padding + 0.001))
})

test('adds up the widths of the families below', () => {
    const single = layoutTree(graph({
        people: [person(1, 0), person(2, 1), person(3, 1), person(4, 1)],
        parents: [2, 3, 4].map((child) => ({ parent: 1, child, inferred: false })),
    }))
    const frame = 2 * TREE.padding + TREE.gutter
    assert.equal(single.width, 3 * W + 2 * TREE.siblingGap + frame)
    assert.equal(centre(nodeOf(single, 1)), centre(nodeOf(single, 3)))

    // The middle child is married: their family is a couple wide.
    const married = layoutTree(graph({
        people: [person(1, 0), person(2, 1), person(3, 1), person(4, 1), person(9, 1)],
        parents: [2, 3, 4].map((child) => ({ parent: 1, child, inferred: false })),
        couples: [{ a: 3, b: 9, inferred: false }],
    }))
    const couple = 2 * W + TREE.coupleGap
    assert.equal(married.width, W + couple + W + 2 * TREE.siblingGap + frame)
    assertNoOverlap(married)

    // A couple wider than their only child: the child sits under the bar.
    const onlyChild = layoutTree(graph({
        people: [person(1, 0), person(2, 0), person(3, 1)],
        couples: [{ a: 1, b: 2, inferred: false }],
        parents: [{ parent: 1, child: 3, inferred: false }],
    }))
    assert.equal(onlyChild.width, couple + frame)
    assert.equal(centre(nodeOf(onlyChild, 3)), linksOf(onlyChild, 'couple')[0].to.x)
    assert.equal(ownLinksOf(onlyChild, 'bus').length, 0, 'a child straight below needs no bus')
})

test('puts each generation on its own row, the oldest at the top', () => {
    const layout = layoutTree(graph({
        people: [person(1, 0), person(2, -1), person(3, -2), person(4, 1), person(5, 2)],
        parents: [
            { parent: 3, child: 2, inferred: false }, { parent: 2, child: 1, inferred: false },
            { parent: 1, child: 4, inferred: false }, { parent: 4, child: 5, inferred: false },
        ],
    }))

    for (const generation of [-2, -1, 0, 1, 2]) {
        const node = layout.nodes.find((n) => n.generation === generation)
        assert.equal(node.y, TREE.padding + (generation + 2) * PITCH)
    }
    assert.equal(layout.height, 4 * PITCH + H + 2 * TREE.padding)
    assert.equal(layout.width, W + 2 * TREE.padding + TREE.gutter)
    assert.equal(trunkOf(layout).length, 0)
})

test('stretches a short chart to the minimum height, centred', () => {
    const layout = layoutTree(graph({ people: [person(1, 0), person(2, 0)], siblings: [{ a: 1, b: 2, inferred: false }] }), { minHeight: 800 })
    const content = PITCH + H + 2 * TREE.padding

    assert.equal(layout.height, 800)
    assert.equal(nodeOf(layout, 1).y, (800 - content) / 2 + TREE.padding + PITCH)
})

test('treats a placeholder as a child as readily as a parent', () => {
    // A grandparent recorded straight to the root: the root's own parent is the unnamed slot.
    const layout = layoutTree(graph({
        people: [person(1, 0), person(7, -2, { relation: 'grandparent', relation_label: 'Grandparent' })],
        parents: [{ parent: 7, child: 'ph-1', inferred: false }],
        placeholders: [{ id: 'ph-1', label: 'Not recorded', line: 'Person1’s parent', generation: -1, children: [1], attach: { kind: 'parent_of', id: 1 } }],
    }))
    const [root, slot, grandparent] = [1, 'ph-1', 7].map((id) => nodeOf(layout, id))

    assert.equal(grandparent.y + PITCH, slot.y)
    assert.equal(slot.y + PITCH, root.y)
    assert.equal(centre(root), centre(slot))
    assert.equal(centre(slot), centre(grandparent))
    assert.equal(linksOf(layout, 'child').length, 2)
    assert.ok(linksOf(layout, 'child').every((link) => link.dotted))
})

test('reads numeric string ids as the same people', () => {
    const layout = layoutTree(graph({
        root: '1',
        people: [person(1, 0), person(2, 1)],
        parents: [{ parent: '1', child: '2', inferred: true }],
    }))

    assert.equal(layout.nodes.length, 3, 'the two people and the root’s unrecorded parents')
    assert.equal(centre(nodeOf(layout, 1)), centre(nodeOf(layout, 2)))
    const [line] = ownLinksOf(layout, 'child')
    assert.ok(line.inferred)
    assert.ok(!line.dotted)
})

test('sets an in-law family beside the spouse, its line above the main bus', () => {
    const layout = layoutTree(graph({
        people: [person(1, 0), person(4, 0, { relation: 'spouse' }), person(2, -1), person(3, -1), person(5, -1), person(6, -1), person(8, 0)],
        couples: [{ a: 2, b: 3, inferred: false }, { a: 1, b: 4, inferred: false }, { a: 5, b: 6, inferred: false }],
        parents: [
            { parent: 2, child: 1, inferred: false }, { parent: 3, child: 1, inferred: false }, { parent: 2, child: 8, inferred: false },
            { parent: 5, child: 4, inferred: false }, { parent: 6, child: 4, inferred: false },
        ],
    }))
    const [root, spouse, inLaw] = [1, 4, 5].map((id) => nodeOf(layout, id))

    assertNoOverlap(layout)
    assert.equal(root.y, spouse.y)
    assert.ok(Math.sign(spouse.x - root.x) === Math.sign(inLaw.x - nodeOf(layout, 2).x), 'the in-laws sit on the spouse’s side')
    const stray = linksOf(layout, 'bus').find((link) => link.steps.includes('p:5:4'))
    assert.equal(stray.from.y, spouse.y - TREE.strayOffset)
    assert.ok(layout.links.every((link) => link.from.x === link.to.x || link.from.y === link.to.y))
})

test('draws nothing for an empty graph', () => {
    assert.deepEqual(layoutTree(graph({ root: null })), { width: 0, height: 0, nodes: [], links: [], rows: [] })
})

test('keeps a line routed above the top row on the canvas', () => {
    // Both of the root's parents have a sister nobody linked to grandparents:
    // the couple hangs from one sister's bar, the other bar reaches over to them.
    const layout = layoutTree(graph({
        people: [person(1, 0), person(2, -1), person(3, -1), person(5, -1), person(6, -1)],
        couples: [{ a: 2, b: 3, inferred: false }],
        parents: [{ parent: 2, child: 1, inferred: false }, { parent: 3, child: 1, inferred: false }],
        siblings: [{ a: 2, b: 5, inferred: false }, { a: 3, b: 6, inferred: false }],
    }))

    assertNoOverlap(layout)
    assert.equal(trunkOf(layout).length, 0)
    const ys = layout.links.flatMap((link) => [link.from.y, link.to.y])
    assert.ok(Math.min(...ys) >= TREE.padding / 2)
    assert.ok(layout.nodes.every((node) => node.y + node.h + TREE.padding <= layout.height))
    const bars = layout.links.filter((link) => link.kind === 'sibling' && link.from.y === link.to.y)
    assert.equal(new Set(bars.map((link) => link.from.y)).size, 2, 'one bar, and one line above it')
})

test('gives the root alone a Parents box above it', () => {
    const layout = layoutTree(graph({ people: [person(1, 0)] }))
    const root = nodeOf(layout, 1)
    const [trunk] = trunkOf(layout)

    assert.equal(layout.nodes.length, 2)
    assert.equal(trunk.id, 'parents-of-1')
    assert.equal(trunk.kind, 'placeholder')
    assert.equal(trunk.generation, -1)
    assert.equal(trunk.y, root.y - PITCH)
    assert.equal(centre(trunk), centre(root))
    assert.deepEqual(layout.links.map((link) => link.kind).sort(), ['child', 'drop'])
    assert.ok(layout.links.every((link) => link.dotted))
    assert.deepEqual(linksOf(layout, 'drop')[0].from, { x: centre(trunk), y: trunk.y + H })
})

test('hangs the root, two siblings and an unnamed sibling’s slot from one Parents box', () => {
    const layout = layoutTree(graph({
        people: [person(1, 0, { grad_year: 1982 }), person(2, 0, { grad_year: 1977 }), person(3, 0, { grad_year: 1984 }), person(9, 1)],
        siblings: [{ a: 1, b: 2, inferred: false }, { a: 1, b: 3, inferred: false }],
        parents: [{ parent: 'ph-1', child: 9, inferred: false }],
        placeholders: [{ id: 'ph-1', label: 'Not recorded', line: 'Person9’s parent', generation: 0, children: [9], attach: { kind: 'sibling_of', id: 1 } }],
    }))
    const trunks = trunkOf(layout)
    const four = [1, 2, 3, 'ph-1'].map((id) => nodeOf(layout, id))
    const centres = four.map(centre)

    assert.equal(trunks.length, 1)
    assert.ok(four.every((node) => node.y === trunks[0].y + PITCH))
    assert.equal(centre(trunks[0]), (Math.min(...centres) + Math.max(...centres)) / 2)
    assert.deepEqual(four.map((node) => node.id).sort((a, b) => nodeOf(layout, a).x - nodeOf(layout, b).x), [2, 1, 3, 'ph-1'])
    assert.equal(linksOf(layout, 'sibling').length, 0)

    const reached = layout.links.filter((link) => link.kind === 'child' && fromTrunk(link)).map((link) => link.to.x).sort((a, b) => a - b)
    assert.deepEqual(reached, [...centres].sort((a, b) => a - b))
    assert.ok(layout.links.filter(fromTrunk).every((link) => link.dotted))
    assertNoOverlap(layout)
})

test('leaves the Parents box out when the root has a recorded parent', () => {
    const recorded = layoutTree(graph({ people: [person(1, 0), person(2, -1)], parents: [{ parent: 2, child: 1, inferred: false }] }))
    const unnamed = layoutTree(graph({
        people: [person(1, 0), person(7, -2)],
        parents: [{ parent: 7, child: 'ph-1', inferred: false }],
        placeholders: [{ id: 'ph-1', label: 'Not recorded', line: 'Person1’s parent', generation: -1, children: [1], attach: { kind: 'parent_of', id: 1 } }],
    }))

    assert.equal(trunkOf(recorded).length, 0)
    assert.equal(trunkOf(unnamed).length, 0)
})

// Someone added by name without a profile: a real person on the chart, with
// no class year, no profile and their own tree.
const notAtTca = (id, generation, extra = {}) => person(id, generation, {
    name: `Person${id} Rowe`, grad_year: null, year_label: null, href: null, tree_href: `/p/${id}/family`,
    relation: 'parent', relation_label: 'Parent', family_only: true, ...extra,
})

test('stands a family-only parent where the Parents box was, over the root and the siblings they share', () => {
    const family = graph({
        people: [person(1, 0, { family_only: false }), notAtTca(2, -1), person(3, 0)],
        parents: [{ parent: 2, child: 1, inferred: false }, { parent: 2, child: 3, inferred: false }],
        siblings: [{ a: 1, b: 3, inferred: false }],
    })
    const layout = layoutTree(family)
    const [root, parent, sibling] = [1, 2, 3].map((id) => nodeOf(layout, id))

    assert.equal(buildModel(family).trunk, null)
    assert.equal(trunkOf(layout).length, 0)
    assert.equal(layout.nodes.length, 3)
    assert.equal(parent.kind, 'person')
    assert.equal(parent.y, root.y - PITCH)
    assert.equal(sibling.y, root.y)
    assert.equal(centre(parent), (centre(root) + centre(sibling)) / 2)

    const reached = linksOf(layout, 'child').map((link) => link.to.x).sort((a, b) => a - b)
    assert.deepEqual(reached, [centre(root), centre(sibling)].sort((a, b) => a - b))
    assert.ok(layout.links.every((link) => !link.dotted), 'a recorded parent is a solid line, not an unnamed slot’s')
    assert.equal(linksOf(layout, 'sibling').length, 0)
    assertNoOverlap(layout)
})

test('hangs a sibling left unticked from the family-only parent too, dotted', () => {
    const layout = layoutTree(graph({
        people: [person(1, 0), notAtTca(2, -1), person(3, 0)],
        parents: [{ parent: 2, child: 1, inferred: false }],
        siblings: [{ a: 1, b: 3, inferred: false }],
    }))
    const [root, parent, sibling] = [1, 2, 3].map((id) => nodeOf(layout, id))

    assert.equal(trunkOf(layout).length, 0)
    assert.equal(parent.y, root.y - PITCH)
    assert.equal(centre(parent), (centre(root) + centre(sibling)) / 2)
    const toSibling = linksOf(layout, 'child').find((link) => link.to.x === centre(sibling))
    assert.ok(toSibling.dotted, 'implied, not recorded')
    assert.ok(!linksOf(layout, 'child').find((link) => link.to.x === centre(root)).dotted)
})

test('marries a second family-only parent to the first, the root under their bar', () => {
    const layout = layoutTree(graph({
        people: [person(1, 0), notAtTca(2, -1), notAtTca(4, -1)],
        couples: [{ a: 2, b: 4, inferred: false }],
        parents: [{ parent: 2, child: 1, inferred: false }, { parent: 4, child: 1, inferred: false }],
    }))
    const [root, father, mother] = [1, 2, 4].map((id) => nodeOf(layout, id))

    assert.equal(trunkOf(layout).length, 0)
    assert.equal(father.y, mother.y)
    assert.equal(father.y, root.y - PITCH)
    assert.equal(Math.abs(mother.x - father.x), W + TREE.coupleGap)
    const [bar] = linksOf(layout, 'couple')
    assert.equal(centre(root), bar.to.x)
    assertNoOverlap(layout)
})

test('labels only the rows that have people, the root’s row by name', () => {
    const layout = layoutTree(graph({ people: [person(1, 0), person(2, 1)], parents: [{ parent: 1, child: 2, inferred: false }] }))

    assert.deepEqual(layout.rows.map((row) => row.generation), [-1, 0, 1])
    for (const row of layout.rows) {
        assert.equal(row.y, layout.nodes.find((node) => node.generation === row.generation).y)
        assert.equal(row.h, H)
    }

    const owner = { name: "Chris Millet '82", relation_label: 'You' }
    const visitor = { name: "Chris Millet '82", relation_label: '' }
    assert.deepEqual([-3, -2, -1, 0, 1, 2, 3].map((generation) => rowLabel(generation, owner)),
        ['Great-grandparents', 'Grandparents', 'Parents', 'You', 'Children', 'Grandchildren', 'Great-grandchildren'])
    assert.equal(rowLabel(0, visitor), 'Chris')
    assert.equal(rowLabel(0, { name: 'Bill Patrick Millet', first: 'Bill Patrick' }), 'Bill Patrick')
    assert.equal(rowLabel(4, owner), '')
})

test('shifts every face and line right by the label gutter', () => {
    const family = graph({ people: [person(1, 0), person(2, 1)], parents: [{ parent: 1, child: 2, inferred: false }] })
    const framed = layoutTree(family)
    const bare = layoutTree(family, { gutter: 0 })

    assert.equal(TREE.gutter, 96)
    assert.equal(framed.width - bare.width, TREE.gutter)
    framed.nodes.forEach((node, index) => assert.equal(node.x - bare.nodes[index].x, TREE.gutter))
    framed.links.forEach((link, index) => assert.equal(link.from.x - bare.links[index].from.x, TREE.gutter))
    assert.ok(framed.nodes.every((node) => node.x >= TREE.gutter + TREE.padding))
})
