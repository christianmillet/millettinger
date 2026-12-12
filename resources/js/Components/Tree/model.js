// The family graph read the way the chart reads it: a couple is one unit
// that sits side by side, each child hangs from exactly one unit, the root
// and their siblings hang from an unnamed "Parents" box when nobody recorded
// theirs, and other parentless siblings share a bar with nobody above it.
// Pure, so the layout and the hover path share one reading and can be
// tested on their own.
//
// People ids are ints and placeholder ids strings ('ph-1'); either can stand
// at either end of any edge, so everything here keys on `idOf`.

/** A numeric string is a person's id; anything else (a placeholder's 'ph-1') passes through. */
export function idOf(value) {
    if (typeof value === 'string' && /^\d+$/.test(value)) {
        return Number(value)
    }

    return value
}

/** "Max Millet '12" → "Max Millet". */
export function plainName(name) {
    return String(name || '').replace(/\s+['’]\d{2}$/, '').trim()
}

/** The name a person goes by first: "Max". */
export function firstName(name) {
    return plainName(name).split(/\s+/)[0] || ''
}

const pairOf = (a, b) => [String(a), String(b)].sort()

/** The keys the layout tags its links with and the hover path walks along. */
export const steps = {
    couple: (a, b) => `c:${pairOf(a, b).join(':')}`,
    parent: (parent, child) => `p:${parent}:${child}`,
    sibling: (group, a, b) => `s:${group}:${pairOf(a, b).join(':')}`,
}

const generationOf = (value) => {
    const number = Number(value)

    return value !== null && value !== undefined && value !== '' && Number.isFinite(number) ? number : 0
}

function compare(left, right) {
    for (let i = 0; i < left.length; i++) {
        if (left[i] !== right[i]) {
            return left[i] < right[i] ? -1 : 1
        }
    }

    return 0
}

/**
 * Read a `tree.graph` into units, sibling groups and the one parent each unit
 * hangs from.
 *
 * @param {object} graph `{ root, people, couples, parents, siblings, placeholders }`
 */
export function buildModel(graph = {}) {
    const nodes = new Map()

    for (const person of graph?.people || []) {
        const id = idOf(person?.id)
        if (id !== null && id !== undefined && !nodes.has(id)) {
            nodes.set(id, { id, kind: 'person', generation: generationOf(person.generation), data: person })
        }
    }
    for (const placeholder of graph?.placeholders || []) {
        const id = idOf(placeholder?.id)
        if (id !== null && id !== undefined && !nodes.has(id)) {
            nodes.set(id, { id, kind: 'placeholder', generation: generationOf(placeholder.generation), data: placeholder })
        }
    }

    let root = idOf(graph?.root)
    if (!nodes.has(root)) {
        const flagged = (graph?.people || []).find((person) => person?.is_root)
        root = flagged ? idOf(flagged.id) : (nodes.keys().next().value ?? null)
    }

    const isPlaceholder = (id) => nodes.get(id)?.kind === 'placeholder'

    // Parent → child edges, from the graph and from what each placeholder
    // says it stands above (`children`, `parent_of`) or below (`child_of`).
    const parentEdges = new Map()
    const addParent = (parentValue, childValue, { inferred = false, implied = false, merge = true } = {}) => {
        const parent = idOf(parentValue)
        const child = idOf(childValue)
        if (!nodes.has(parent) || !nodes.has(child) || parent === child || parentEdges.has(`${child}>${parent}`)) {
            return false
        }
        const key = `${parent}>${child}`
        const existing = parentEdges.get(key)
        if (existing) {
            if (merge) {
                existing.inferred = existing.inferred && !!inferred
                existing.implied = existing.implied && implied
            }

            return false
        }
        parentEdges.set(key, { parent, child, inferred: !!inferred, implied, step: steps.parent(parent, child) })

        return true
    }

    for (const edge of graph?.parents || []) {
        addParent(edge?.parent, edge?.child, { inferred: edge?.inferred })
    }
    for (const placeholder of graph?.placeholders || []) {
        for (const child of placeholder?.children || []) {
            addParent(placeholder.id, child, { merge: false })
        }
        const attach = placeholder?.attach || {}
        if (attach.kind === 'parent_of') {
            addParent(placeholder.id, attach.id, { merge: false })
        } else if (attach.kind === 'child_of') {
            addParent(attach.id, placeholder.id, { merge: false })
        }
    }

    const parentsOf = (id) => [...parentEdges.values()].filter((edge) => edge.child === id)
    const hasParents = (id) => parentsOf(id).length > 0

    const couples = []
    const coupled = new Set()
    for (const couple of graph?.couples || []) {
        const a = idOf(couple?.a)
        const b = idOf(couple?.b)
        const key = steps.couple(a, b)
        if (!nodes.has(a) || !nodes.has(b) || a === b || coupled.has(key)
            || parentEdges.has(`${a}>${b}`) || parentEdges.has(`${b}>${a}`)) {
            continue
        }
        coupled.add(key)
        couples.push({ a, b, inferred: !!couple.inferred, step: key })
    }

    // Siblings: the recorded pairs, and every placeholder standing `sibling_of` someone.
    const siblingPairs = []
    for (const pair of graph?.siblings || []) {
        const a = idOf(pair?.a)
        const b = idOf(pair?.b)
        if (nodes.has(a) && nodes.has(b) && a !== b) {
            siblingPairs.push({ a, b, inferred: !!pair.inferred })
        }
    }
    for (const placeholder of graph?.placeholders || []) {
        const attach = placeholder?.attach || {}
        const id = idOf(placeholder?.id)
        const of = idOf(attach.id)
        if (attach.kind === 'sibling_of' && nodes.has(id) && nodes.has(of) && id !== of) {
            siblingPairs.push({ a: id, b: of, inferred: false })
        }
    }

    // A sibling of someone whose parents are on the chart has those parents,
    // recorded or not: hang them there (dotted) rather than under a bar.
    for (let changed = true, rounds = 0; changed && rounds < 50; rounds++) {
        changed = false
        for (const pair of siblingPairs) {
            const ofA = parentsOf(pair.a)
            const ofB = parentsOf(pair.b)
            const [from, to] = ofA.length && !ofB.length ? [ofA, pair.b] : ofB.length && !ofA.length ? [ofB, pair.a] : [[], null]
            for (const edge of from) {
                changed = addParent(edge.parent, to, { inferred: pair.inferred || edge.inferred, implied: true }) || changed
            }
        }
    }

    // The trunk: when nobody recorded the root's parents, an unnamed
    // "Parents" box stands in the row above the root and every sibling
    // joined to them (an unnamed sibling's slot too), so every tree has
    // something to hang from. Other parentless families keep their bar.
    let trunk = null
    if (nodes.has(root) && !hasParents(root)) {
        const family = [root]
        for (let i = 0; i < family.length; i++) {
            for (const pair of siblingPairs) {
                const other = pair.a === family[i] ? pair.b : pair.b === family[i] ? pair.a : null
                if (other !== null && !family.includes(other)) family.push(other)
            }
        }
        trunk = `parents-of-${root}`
        const generation = nodes.get(root).generation - 1
        nodes.set(trunk, {
            id: trunk,
            kind: 'placeholder',
            generation,
            data: {
                id: trunk, label: 'Parents', line: 'Not recorded', generation, synthetic: true,
                children: family, attach: { kind: 'parent_of', id: root },
            },
        })
        for (const member of family) {
            const touching = siblingPairs.filter((pair) => pair.a === member || pair.b === member)
            addParent(trunk, member, { inferred: member !== root && touching.length > 0 && touching.every((pair) => pair.inferred) })
        }
    }

    // Couples become units, a remarriage extending the row at whichever end it meets.
    let units = []
    const unitOf = new Map()
    const newUnit = (members) => {
        const unit = { members, couples: [], virtual: false }
        units.push(unit)
        members.forEach((member) => unitOf.set(member, unit))

        return unit
    }
    const joinEnds = (left, right, a, b) => {
        const first = (list) => list[0]
        const last = (list) => list[list.length - 1]
        if (last(left) === a && first(right) === b) return [...left, ...right]
        if (first(left) === a && last(right) === b) return [...right, ...left]
        if (last(left) === a && last(right) === b) return [...left, ...[...right].reverse()]
        if (first(left) === a && first(right) === b) return [...[...right].reverse(), ...left]

        return null
    }

    for (const couple of couples) {
        const unitA = unitOf.get(couple.a)
        const unitB = unitOf.get(couple.b)
        if (!unitA && !unitB) {
            newUnit([couple.a, couple.b]).couples.push(couple)
        } else if (unitA && unitB) {
            if (unitA === unitB) {
                unitA.couples.push(couple)
                continue
            }
            const joined = joinEnds(unitA.members, unitB.members, couple.a, couple.b)
            if (joined) {
                unitA.members = joined
                unitA.couples.push(...unitB.couples, couple)
                unitB.members.forEach((member) => unitOf.set(member, unitA))
                units = units.filter((unit) => unit !== unitB)
            }
        } else {
            const [unit, inside, outside] = unitA ? [unitA, couple.a, couple.b] : [unitB, couple.b, couple.a]
            if (unit.members[0] === inside && unit.members[unit.members.length - 1] !== inside) {
                unit.members.unshift(outside)
            } else {
                unit.members.push(outside)
            }
            unitOf.set(outside, unit)
            unit.couples.push(couple)
        }
    }
    for (const id of nodes.keys()) {
        if (!unitOf.has(id)) {
            newUnit([id])
        }
    }
    units.forEach((unit, index) => {
        unit.key = `u${index}`
        unit.placeholder = unit.members.some(isPlaceholder)
        const parented = unit.members.find(hasParents)
        unit.row = unit.members.includes(root)
            ? nodes.get(root).generation
            : nodes.get(parented ?? unit.members[0]).generation
        unit.children = []
        unit.primary = null
        unit.blood = null
    })

    // Parentless siblings: one group per connected set, each with a bar and no box.
    const lead = new Map()
    const find = (id) => {
        while (lead.has(id) && lead.get(id) !== id) {
            id = lead.get(id)
        }

        return id
    }
    const groupPairs = siblingPairs.filter((pair) => !hasParents(pair.a) && !hasParents(pair.b))
    for (const pair of groupPairs) {
        for (const id of [pair.a, pair.b]) {
            if (!lead.has(id)) lead.set(id, id)
        }
        const [x, y] = [find(pair.a), find(pair.b)]
        if (x !== y) lead.set(y, x)
    }
    const byLead = new Map()
    for (const id of nodes.keys()) {
        if (lead.has(id)) {
            const key = find(id)
            if (!byLead.has(key)) byLead.set(key, [])
            byLead.get(key).push(id)
        }
    }

    const order = (id) => {
        const node = nodes.get(id)
        const year = Number(node?.data?.grad_year)

        return [isPlaceholder(id) ? 1 : 0, node?.data?.grad_year != null && Number.isFinite(year) ? year : Infinity,
            plainName(node?.data?.name).toLowerCase(), String(id)]
    }
    const byOrder = (a, b) => compare(order(a), order(b))

    const groups = [...byLead.values()].filter((members) => members.length > 1).map((members, index) => {
        const sorted = [...members].sort(byOrder)
        const touching = (id) => groupPairs.filter((pair) => pair.a === id || pair.b === id)
        const inferred = new Set(sorted.filter((id) => touching(id).length && touching(id).every((pair) => pair.inferred)))

        return {
            key: `g${index}`,
            members: sorted,
            virtual: true,
            inferred,
            row: Math.min(...sorted.map((id) => unitOf.get(id).row)) - 1,
            children: [],
        }
    })

    // Who each unit could hang from: a real parent's unit, or its sibling bar.
    const candidates = []
    for (const id of nodes.keys()) {
        const own = unitOf.get(id)
        const byUnit = new Map()
        for (const edge of parentsOf(id)) {
            const parentUnit = unitOf.get(edge.parent)
            if (parentUnit === own) continue
            if (!byUnit.has(parentUnit)) byUnit.set(parentUnit, [])
            byUnit.get(parentUnit).push(edge)
        }
        for (const [parent, edges] of byUnit) {
            candidates.push({
                parent,
                member: id,
                edges,
                group: false,
                inferred: edges.every((edge) => edge.inferred),
                dotted: parent.placeholder || isPlaceholder(id) || edges.every((edge) => edge.implied),
            })
        }
    }
    for (const group of groups) {
        for (const id of group.members) {
            candidates.push({ parent: group, member: id, edges: [], group: true, inferred: group.inferred.has(id), dotted: true })
        }
    }

    // Everyone's distance from the root, along every kind of line.
    const adjacency = new Map([...nodes.keys()].map((id) => [id, []]))
    const connect = (a, b, step) => {
        adjacency.get(a).push({ to: b, step })
        adjacency.get(b).push({ to: a, step })
    }
    for (const couple of couples) connect(couple.a, couple.b, couple.step)
    for (const edge of parentEdges.values()) connect(edge.parent, edge.child, edge.step)
    for (const group of groups) {
        group.members.forEach((a, i) => group.members.slice(i + 1).forEach((b) => connect(a, b, steps.sibling(group.key, a, b))))
    }

    const distance = new Map()
    if (nodes.has(root)) {
        distance.set(root, 0)
        const queue = [root]
        while (queue.length) {
            const id = queue.shift()
            for (const { to } of adjacency.get(id)) {
                if (!distance.has(to)) {
                    distance.set(to, distance.get(id) + 1)
                    queue.push(to)
                }
            }
        }
    }
    const far = (id) => distance.get(id) ?? Infinity

    // Each unit hangs from one parent: the one reached through the member
    // nearest the root, a generation up, recorded before guessed. A parent
    // must sit in a higher row, so the hanging never loops.
    candidates.forEach((candidate, index) => {
        candidate.index = index
    })
    for (const unit of units) {
        const options = candidates.filter((candidate) => unitOf.get(candidate.member) === unit
            && (candidate.group || candidate.parent.row < unit.row))
        const rank = (candidate) => [far(candidate.member),
            candidate.group ? 0 : Math.abs(unit.row - candidate.parent.row - 1),
            candidate.inferred ? 1 : 0, candidate.dotted ? 1 : 0, candidate.index]
        const best = options.sort((a, b) => compare(rank(a), rank(b)))[0] || null
        if (best) {
            unit.primary = best
            unit.blood = best.member
            best.primary = true
            best.parent.children.push(unit)
        }
    }

    // Children in class order; a married child's spouse goes on the side
    // away from the middle of the family, so the siblings stay together.
    for (const parent of [...units, ...groups]) {
        parent.children.sort((a, b) => byOrder(a.blood, b.blood))
        const middle = (parent.children.length - 1) / 2
        parent.children.forEach((child, index) => {
            if (child.members.length < 2) return
            const bloodFirst = child.members[0] === child.blood
            const bloodLast = child.members[child.members.length - 1] === child.blood
            if ((index < middle && bloodFirst) || (index >= middle && bloodLast && !bloodFirst)) {
                child.members.reverse()
            }
        })
    }
    const rootUnit = unitOf.get(root)
    if (rootUnit && !rootUnit.primary && rootUnit.members.length === 2 && rootUnit.members[1] === root) {
        rootUnit.members.reverse()
    }

    return {
        nodes, root, trunk, units, groups, unitOf, candidates, parentEdges, couples, adjacency, distance, isPlaceholder,
    }
}
