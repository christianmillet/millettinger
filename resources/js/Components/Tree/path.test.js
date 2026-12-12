import assert from 'node:assert/strict'
import test from 'node:test'

import { layoutTree } from './layout.js'
import { buildModel } from './model.js'
import { relationPath, relationSentence } from './path.js'

const person = (id, generation, relation, label, extra = {}) => ({
    id, name: extra.name || `Person${id} Millet '8${id % 10}`, grad_year: 1980 + id, year_label: null, face: null,
    href: `/p/${id}/family`, deceased: false, is_root: relation === 'self', relation, relation_label: label,
    generation, inferred: false, evidence: null, confidence: null, direct: false, ...extra,
})

// Beth at the centre: her parents Jon and Ann, Jon's parents above them, an
// aunt (Jon's sister) and her son; a brother with a daughter; a nephew whose
// parent is not recorded.
function family(rootLabel = 'You') {
    return {
        root: 1,
        people: [
            person(1, 0, 'self', rootLabel, { name: 'Beth Millet ’84' }),
            person(2, -1, 'parent', 'Parent', { name: 'Jon Millet ’58' }),
            person(3, -1, 'parent', 'Parent', { name: 'Ann Millet ’59' }),
            person(4, -2, 'grandparent', 'Grandparent', { name: 'Hal Millet' }),
            person(5, -1, 'aunt_uncle', 'Aunt or uncle', { name: 'Sue Rowe ’61' }),
            person(6, 0, 'cousin', 'Cousin', { name: 'Tim Rowe ’88' }),
            person(7, 0, 'sibling', 'Sibling', { name: 'Rob Millet ’86' }),
            person(8, 1, 'niece_nephew', 'Niece or nephew', { name: 'Kay Millet ’12' }),
            person(9, 1, 'niece_nephew', 'Niece or nephew', { name: 'Billy Millet ’14', inferred: true, evidence: 'Millet, class of 2014' }),
        ],
        couples: [{ a: 2, b: 3, inferred: false }],
        parents: [
            { parent: 4, child: 2, inferred: false }, { parent: 4, child: 5, inferred: false },
            { parent: 2, child: 1, inferred: false }, { parent: 3, child: 1, inferred: false },
            { parent: 2, child: 7, inferred: false }, { parent: 5, child: 6, inferred: false },
            { parent: 7, child: 8, inferred: false }, { parent: 'ph-1', child: 9, inferred: true },
        ],
        siblings: [],
        placeholders: [{ id: 'ph-1', label: 'Not recorded', line: 'Billy’s parent', generation: 0, children: [9], attach: { kind: 'sibling_of', id: 1 } }],
    }
}

test('walks from a cousin back to the root through the generations above', () => {
    const path = relationPath(family(), 6)

    assert.deepEqual(path.nodes, [6, 5, 4, 2, 1])
    assert.deepEqual(path.steps, ['p:5:6', 'p:4:5', 'p:4:2', 'p:2:1'])
    assert.equal(relationPath(family(), 1).nodes.length, 1)
    assert.equal(relationPath(family(), 99), null)
})

test('says the relation, and who it runs through, to the owner', () => {
    const graph = family('You')

    assert.equal(relationSentence(graph, 6), 'Your cousin, through Jon')
    assert.equal(relationSentence(graph, 8), 'Your niece or nephew, through Rob')
    assert.equal(relationSentence(graph, 2), 'Your parent')
    assert.equal(relationSentence(graph, 1), '')
    assert.equal(relationSentence(graph, 'ph-1'), '')
})

test('names the root for anyone else, and hedges a guess', () => {
    const graph = family('')

    assert.equal(relationSentence(graph, 6), 'Beth’s cousin, through Jon')
    assert.equal(relationSentence(graph, 9), 'Perhaps Beth’s niece or nephew')
    assert.equal(relationSentence(family('You'), 9), 'Perhaps your niece or nephew')
})

test('lights the lines along the path and no others', () => {
    const graph = family()
    const layout = layoutTree(graph)
    const path = relationPath(graph, 9)
    const steps = new Set(path.steps)
    const lit = layout.links.filter((link) => link.steps.some((step) => steps.has(step)))

    // Billy hangs from his unnamed parent, who stands beside Beth under her parents.
    assert.deepEqual(path.nodes, [9, 'ph-1', 2, 1])
    assert.ok(lit.some((link) => link.kind === 'child' && link.to.x === layout.nodes.find((n) => n.id === 9).x + 56))
    assert.ok(lit.some((link) => link.kind === 'drop'))
    assert.ok(!lit.some((link) => link.steps.includes('p:5:6')), 'the cousin’s line stays dark')
    assert.ok(lit.every((link) => link.from.x === link.to.x || link.from.y === link.to.y))
})

test('runs a path through the root’s unrecorded parents', () => {
    const graph = {
        root: 1,
        people: [person(1, 0, 'self', 'You'), person(2, 0, 'sibling', 'Sibling', { name: 'Ann Lee' }), person(3, 1, 'niece_nephew', 'Niece or nephew')],
        couples: [],
        parents: [{ parent: 2, child: 3, inferred: false }],
        siblings: [{ a: 1, b: 2, inferred: false }],
        placeholders: [],
    }
    const model = buildModel(graph)
    const path = relationPath(graph, 3, model)
    const layout = layoutTree(graph)
    const lit = layout.links.filter((link) => link.steps.some((step) => path.steps.includes(step)))

    assert.equal(model.trunk, 'parents-of-1')
    assert.deepEqual(path.nodes, [3, 2, 'parents-of-1', 1])
    assert.equal(relationSentence(graph, 3, model), 'Your niece or nephew, through Ann')
    assert.equal(relationSentence(graph, 2, model), 'Your sibling')
    assert.ok(lit.some((link) => link.kind === 'drop' && link.steps.includes('p:parents-of-1:1')))
    assert.equal(lit.filter((link) => link.kind === 'child').length, 3, 'Ann’s line, the root’s line, and Ann to her child')
})

test('runs a cousin under an unnamed aunt or uncle through the root’s parent', () => {
    const graph = family()
    graph.people.push(person(10, 0, 'cousin', 'Cousin', { name: 'Lou Hart ’90' }))
    graph.parents.push({ parent: 'ph-2', child: 10, inferred: false })
    graph.placeholders.push({ id: 'ph-2', label: 'Not recorded', line: 'Lou’s parent', generation: -1, children: [10], attach: { kind: 'sibling_of', id: 2 } })

    const layout = layoutTree(graph)
    const slot = layout.nodes.find((node) => node.id === 'ph-2')
    const jon = layout.nodes.find((node) => node.id === 2)

    assert.equal(slot.y, jon.y, 'the unnamed parent stands beside Jon, under Jon’s father')
    assert.equal(relationSentence(graph, 10), 'Your cousin, through Jon')
    assert.deepEqual(relationPath(graph, 10).nodes, [10, 'ph-2', 4, 2, 1])
})

test('runs a nephew an in-law recorded through the spouse, beside the spouse', () => {
    const graph = {
        root: 1,
        people: [
            person(1, 0, 'self', 'You', { name: 'Chris Millet ’81' }),
            person(4, 0, 'spouse', 'Spouse', { name: 'Jenni Millet ’84' }),
            person(7, 0, 'sibling', 'Sibling', { name: 'Greg Millet ’87' }),
            person(9, 1, 'niece_nephew', 'Niece or nephew', { name: 'Ty Lane ’10' }),
        ],
        couples: [{ a: 1, b: 4, inferred: false }],
        parents: [{ parent: 'ph-1', child: 9, inferred: false }],
        siblings: [{ a: 1, b: 7, inferred: false }],
        placeholders: [{ id: 'ph-1', label: 'Not recorded', line: 'Ty’s parent', generation: 0, children: [9], attach: { kind: 'sibling_of', id: 4 } }],
    }
    const layout = layoutTree(graph)
    const at = (id) => layout.nodes.find((node) => node.id === id)

    assert.equal(relationSentence(graph, 9), 'Your niece or nephew, through Jenni')
    assert.ok(Math.sign(at(4).x - at(1).x) === Math.sign(at('ph-1').x - at(4).x), 'the in-law’s side of the family sits past the spouse')

    // The two sibling bars never share a run.
    const bars = layout.links.filter((link) => link.kind === 'sibling' && link.from.y === link.to.y)
    for (const a of bars) {
        for (const b of bars) {
            if (a === b || a.from.y !== b.from.y) continue
            const [a1, a2] = [a.from.x, a.to.x].sort((p, q) => p - q)
            const [b1, b2] = [b.from.x, b.to.x].sort((p, q) => p - q)
            assert.ok(a2 <= b1 || b2 <= a1 || a.steps.some((step) => b.steps.includes(step)), 'bars of different families overlap')
        }
    }

    // Hovering Ty lights the route over to Jenni, not Greg's bar.
    const steps = new Set(relationPath(graph, 9).steps)
    const lit = layout.links.filter((link) => link.steps.some((step) => steps.has(step)))
    assert.ok(lit.some((link) => link.kind === 'sibling' && link.to.x === at(4).x + 56 && link.to.y === at(4).y))
    assert.ok(!lit.some((link) => link.steps.some((step) => step.includes(':7'))))
})

test('says a family-only parent is your parent, and walks a sibling back through them', () => {
    const graph = {
        root: 1,
        people: [
            person(1, 0, 'self', 'You', { name: 'Beth Millet ’84' }),
            person(2, -1, 'parent', 'Parent', { name: 'Ann Rowe', grad_year: null, href: null, tree_href: '/p/2/family', family_only: true }),
            person(3, 0, 'sibling', 'Sibling', { name: 'Rob Millet ’86' }),
        ],
        couples: [],
        parents: [{ parent: 2, child: 1, inferred: false }, { parent: 2, child: 3, inferred: false }],
        siblings: [{ a: 1, b: 3, inferred: false }],
        placeholders: [],
    }
    const model = buildModel(graph)

    assert.equal(model.trunk, null)
    assert.equal(relationSentence(graph, 2, model), 'Your parent')
    assert.deepEqual(relationPath(graph, 3, model).nodes, [3, 2, 1])
})
