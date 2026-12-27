// Where every face and line of the family chart goes, in px from the top
// left. Rows are generations (the oldest at the top); a couple sits side by
// side joined by a bar, their children hang from the bar's middle by a drop,
// a bus and one line each. The root's generation always has a trunk above
// it (an unnamed "Parents" box when none were recorded); other parentless
// siblings share a dotted bar instead. Kept apart from the component so the geometry can be tested on its own.

import { buildModel, firstName, steps } from './model.js'

export const TREE = {
    nodeWidth: 112,
    nodeHeight: 128,
    // Between the two halves of a couple.
    coupleGap: 12,
    // Between brothers and sisters, and between their families.
    siblingGap: 24,
    // Between one generation's row and the next.
    rowGap: 104,
    // The bus runs this far above the children's row.
    busOffset: 20,
    // A second parent's line (an in-law family beside the main one) runs
    // higher, so it never rides along another family's bus.
    strayOffset: 44,
    // Between families with no line between them.
    forestGap: 48,
    padding: 40,
    // Room at the left of every row for its label ("Parents", "Children").
    gutter: 96,
    minHeight: 0,
}

const ROW_LABELS = { '-3': 'Great-grandparents', '-2': 'Grandparents', '-1': 'Parents', 1: 'Children', 2: 'Grandchildren', 3: 'Great-grandchildren' }

/**
 * The faint label at the start of a row: "Great-grandparents" … "Great-grandchildren",
 * and for the root's own row their first name, or "You" to the owner.
 *
 * @param {number} generation
 * @param {object|null} root the root person from `graph.people`
 */
export function rowLabel(generation, root = null) {
    if (Number(generation) === 0) {
        return root?.relation_label === 'You' ? 'You' : root?.first || firstName(root?.name)
    }

    return ROW_LABELS[generation] || ''
}

/**
 * Lay the family graph out as a chart.
 *
 * @param {object} graph `tree.graph`
 * @param {Partial<typeof TREE>} options
 * @returns {{
 *   width: number, height: number,
 *   nodes: Array<{id: number|string, x: number, y: number, w: number, h: number, kind: 'person'|'placeholder', generation: number}>,
 *   links: Array<{kind: 'couple'|'drop'|'bus'|'child'|'sibling', from: {x: number, y: number}, to: {x: number, y: number}, inferred: boolean, dotted: boolean, steps: string[]}>,
 *   rows: Array<{generation: number, y: number, h: number}>,
 * }}
 */
export function layoutTree(graph, options = {}) {
    const o = { ...TREE, ...options }
    const model = buildModel(graph)
    const { nodes, root, units, groups, unitOf, candidates } = model
    const w = o.nodeWidth
    const h = o.nodeHeight

    if (!nodes.size) {
        return { width: 0, height: Math.max(0, o.minHeight), nodes: [], links: [], rows: [] }
    }

    // How wide each unit's family is: its own members side by side, or its
    // children's families with gaps between, whichever is wider.
    const measure = (parent) => {
        const own = parent.virtual ? 0 : parent.members.length * w + (parent.members.length - 1) * o.coupleGap
        let kids = 0
        parent.children.forEach((child, index) => {
            kids += measure(child) + (index ? o.siblingGap : 0)
        })
        parent.ownWidth = own
        parent.kidsWidth = kids
        parent.width = Math.max(own, kids)

        return parent.width
    }

    // Children first, then the parents centred over the first and last of
    // them (kept inside their own family's width so families never overlap).
    const place = (parent, edge, at) => {
        let x = edge + (parent.width - parent.kidsWidth) / 2
        for (const child of parent.children) {
            place(child, x, at)
            x += child.width + o.siblingGap
        }
        if (parent.virtual) {
            return
        }
        let centre = edge + parent.width / 2
        if (parent.children.length) {
            const anchors = parent.children.map((child) => at.get(child.blood).x + w / 2)
            centre = (Math.min(...anchors) + Math.max(...anchors)) / 2
            centre = Math.min(Math.max(centre, edge + parent.ownWidth / 2), edge + parent.width - parent.ownWidth / 2)
        }
        const start = centre - parent.ownWidth / 2
        parent.members.forEach((member, index) => {
            at.set(member, { x: start + index * (w + o.coupleGap), row: parent.row })
        })
    }

    // Every family with nobody above it is a tree of its own.
    const tops = [
        ...groups.filter((group) => group.children.length),
        ...units.filter((unit) => !unit.primary),
    ]
    const topOf = (unit) => {
        let parent = unit
        while (parent.primary) {
            parent = parent.primary.parent
        }

        return parent
    }
    const rootTop = unitOf.has(root) ? topOf(unitOf.get(root)) : tops[0]

    const trees = tops.map((top) => {
        measure(top)
        const at = new Map()
        place(top, 0, at)

        return { top, at, offset: 0 }
    })

    const extents = (tree) => {
        const rows = new Map()
        for (const { x, row } of tree.at.values()) {
            const span = rows.get(row) || { min: Infinity, max: -Infinity }
            span.min = Math.min(span.min, x + tree.offset)
            span.max = Math.max(span.max, x + tree.offset + w)
            rows.set(row, span)
        }

        return rows
    }

    // The root's tree in the middle; every other family to the side its
    // nearest line reaches into, slid in as close as its rows allow.
    const home = trees.find((tree) => tree.top === rootTop) || trees[0]
    const others = trees.filter((tree) => tree !== home)
    const rootX = home.at.has(root) ? home.at.get(root).x + w / 2 : home.top.width / 2
    const anchorOf = (tree) => {
        for (const candidate of candidates) {
            if (candidate.primary) continue
            const parentMembers = candidate.parent.members
            if (home.at.has(candidate.member) && parentMembers.some((member) => tree.at.has(member))) {
                return home.at.get(candidate.member).x + w / 2
            }
            if (tree.at.has(candidate.member) && !candidate.group && parentMembers.some((member) => home.at.has(member))) {
                return Math.min(...parentMembers.map((member) => home.at.get(member)?.x ?? Infinity)) + w / 2
            }
        }

        return null
    }
    const rightward = []
    const leftward = []
    others.forEach((tree) => {
        tree.anchor = anchorOf(tree)
    })
    others.filter((tree) => tree.anchor !== null).forEach((tree) => (tree.anchor < rootX ? leftward : rightward).push(tree))
    others.filter((tree) => tree.anchor === null).forEach((tree, index) => (index % 2 ? leftward : rightward).push(tree))
    // Nearest the root's tree first; families with no line to it last.
    const nearest = (direction) => (a, b) => {
        if (a.anchor === null || b.anchor === null) {
            return (a.anchor === null) - (b.anchor === null)
        }

        return direction * (a.anchor - b.anchor)
    }
    rightward.sort(nearest(1))
    leftward.sort(nearest(-1))

    const contour = extents(home)
    const absorb = (tree) => {
        for (const [row, span] of extents(tree)) {
            const current = contour.get(row) || { min: Infinity, max: -Infinity }
            contour.set(row, { min: Math.min(current.min, span.min), max: Math.max(current.max, span.max) })
        }
    }
    const allSpans = () => [...contour.values()]
    for (const tree of rightward) {
        let offset = -Infinity
        const own = extents(tree)
        for (const [row, span] of own) {
            if (contour.has(row)) offset = Math.max(offset, contour.get(row).max + o.forestGap - span.min)
        }
        if (offset === -Infinity) {
            offset = Math.max(...allSpans().map((span) => span.max)) + o.forestGap - Math.min(...[...own.values()].map((span) => span.min))
        }
        tree.offset = offset
        absorb(tree)
    }
    for (const tree of leftward) {
        let offset = Infinity
        const own = extents(tree)
        for (const [row, span] of own) {
            if (contour.has(row)) offset = Math.min(offset, contour.get(row).min - o.forestGap - span.max)
        }
        if (offset === Infinity) {
            offset = Math.min(...allSpans().map((span) => span.min)) - o.forestGap - Math.max(...[...own.values()].map((span) => span.max))
        }
        tree.offset = offset
        absorb(tree)
    }

    // Absolute positions: x from the leftmost face past the label gutter, y by generation.
    const position = new Map()
    for (const tree of trees) {
        for (const [id, spot] of tree.at) {
            position.set(id, { x: spot.x + tree.offset, row: spot.row })
        }
    }
    const minX = Math.min(...[...position.values()].map((spot) => spot.x))
    const maxX = Math.max(...[...position.values()].map((spot) => spot.x + w))
    const rows = [...position.values()].map((spot) => spot.row)
    const minRow = Math.min(...rows)
    const maxRow = Math.max(...rows)
    const pitch = h + o.rowGap
    const contentHeight = (maxRow - minRow) * pitch + h + 2 * o.padding
    const height = Math.max(contentHeight, o.minHeight)
    const top = o.padding + (height - contentHeight) / 2
    const rowTop = (row) => top + (row - minRow) * pitch

    for (const spot of position.values()) {
        spot.x = spot.x - minX + o.padding + o.gutter
        spot.y = rowTop(spot.row)
    }
    const width = maxX - minX + 2 * o.padding + o.gutter

    const centreOf = (id) => position.get(id).x + w / 2
    const topOfNode = (id) => position.get(id).y

    const links = []
    const add = (kind, x1, y1, x2, y2, { inferred = false, dotted = false, steps: tags = [] } = {}) => {
        if (x1 === x2 && y1 === y2) return
        links.push({ kind, from: { x: x1, y: y1 }, to: { x: x2, y: y2 }, inferred: !!inferred, dotted: !!dotted, steps: [...new Set(tags)] })
    }

    // Where a child's line leaves its parents: the middle of the bar between
    // them, or the bottom of a parent on their own.
    const originOf = (unit, child) => {
        const recorded = unit.members.filter((member) => model.parentEdges.has(`${member}>${child}`))
        if (unit.members.length > 1) {
            const bar = unit.couples.find((couple) => recorded.includes(couple.a) && recorded.includes(couple.b))
                || unit.couples.find((couple) => recorded.includes(couple.a) || recorded.includes(couple.b))
                || unit.couples[0]
            if (bar) {
                const [a, b] = [bar.a, bar.b].sort((p, q) => position.get(p).x - position.get(q).x)

                return {
                    key: bar.step, bar, recorded,
                    x: (position.get(a).x + w + position.get(b).x) / 2,
                    y: topOfNode(a) + h / 2,
                }
            }
        }
        const single = recorded[0] ?? unit.members[0]

        return { key: `n:${single}`, bar: null, recorded, x: centreOf(single), y: topOfNode(single) + h }
    }

    const barSteps = new Map()
    for (const unit of units) {
        const hanging = candidates.filter((candidate) => candidate.parent === unit)
        const byOrigin = new Map()
        for (const candidate of hanging) {
            const origin = originOf(unit, candidate.member)
            if (!byOrigin.has(origin.key)) byOrigin.set(origin.key, { origin, kids: [] })
            byOrigin.get(origin.key).kids.push(candidate)
        }

        for (const { origin, kids } of byOrigin.values()) {
            const tagsOf = (candidate) => candidate.edges.map((edge) => edge.step)
            const hung = kids.filter((candidate) => candidate.primary)
            const strays = kids.filter((candidate) => !candidate.primary)

            if (origin.bar) {
                for (const candidate of kids) {
                    for (const edge of candidate.edges) {
                        const key = `${origin.bar.step}|${edge.parent}`
                        barSteps.set(key, [...(barSteps.get(key) || []), edge.step])
                    }
                }
            }

            if (hung.length) {
                const deepest = Math.max(...hung.map((candidate) => topOfNode(candidate.member) - o.busOffset))
                add('drop', origin.x, origin.y, origin.x, deepest, {
                    inferred: hung.every((candidate) => candidate.inferred),
                    dotted: unit.placeholder,
                    steps: hung.flatMap(tagsOf),
                })
                for (const candidate of hung) {
                    const x = centreOf(candidate.member)
                    const y = topOfNode(candidate.member)
                    const style = { inferred: candidate.inferred, dotted: candidate.dotted, steps: tagsOf(candidate) }
                    add('bus', origin.x, y - o.busOffset, x, y - o.busOffset, style)
                    add('child', x, y - o.busOffset, x, y, style)
                }
            }

            for (const candidate of strays) {
                const x = centreOf(candidate.member)
                const y = topOfNode(candidate.member)
                const style = { inferred: candidate.inferred, dotted: candidate.dotted, steps: tagsOf(candidate) }
                add('drop', origin.x, origin.y, origin.x, y - o.strayOffset, style)
                add('bus', origin.x, y - o.strayOffset, x, y - o.strayOffset, style)
                add('child', x, y - o.strayOffset, x, y, style)
            }
        }

        // The couple's bar in two halves, so a path through one partner lights only their side.
        for (const couple of unit.couples) {
            const [a, b] = [couple.a, couple.b].sort((p, q) => position.get(p).x - position.get(q).x)
            const x1 = position.get(a).x + w
            const x2 = position.get(b).x
            const y = topOfNode(a) + h / 2
            const middle = (x1 + x2) / 2
            const style = { inferred: couple.inferred, dotted: model.isPlaceholder(a) || model.isPlaceholder(b) }
            add('couple', x1, y, middle, y, { ...style, steps: [couple.step, ...(barSteps.get(`${couple.step}|${a}`) || [])] })
            add('couple', middle, y, x2, y, { ...style, steps: [couple.step, ...(barSteps.get(`${couple.step}|${b}`) || [])] })
        }
    }

    // Parentless brothers and sisters: a dotted bar above the ones hanging
    // from it, a tick down to each. A sibling who sits elsewhere (married
    // into the middle of another family) is reached by a line above the
    // bar, so two families' bars never run together.
    for (const group of groups) {
        const hangs = (member) => unitOf.get(member).primary?.parent === group
        const onBar = group.members.some(hangs) ? group.members.filter(hangs) : [...group.members]
        const y = Math.min(...onBar.map(topOfNode)) - o.busOffset
        const ends = [Math.min(...onBar.map(centreOf)), Math.max(...onBar.map(centreOf))]
        const strayY = Math.min(...group.members.map(topOfNode)) - o.strayOffset
        const barX = new Map(group.members.map((member) => {
            if (onBar.includes(member)) return [member, centreOf(member)]
            const x = centreOf(member)

            return [member, Math.abs(x - ends[0]) <= Math.abs(x - ends[1]) ? ends[0] : ends[1]]
        }))
        const pairsWith = (member) => group.members.filter((other) => other !== member)
            .map((other) => steps.sibling(group.key, member, other))
        const style = (member) => ({ dotted: true, inferred: group.inferred.has(member), steps: pairsWith(member) })

        const stops = [...new Set(onBar.map(centreOf))].sort((a, b) => a - b)
        stops.slice(0, -1).forEach((x1, index) => {
            const x2 = stops[index + 1]
            const across = group.members.flatMap((a) => group.members
                .filter((b) => barX.get(a) <= x1 && barX.get(b) >= x2)
                .map((b) => steps.sibling(group.key, a, b)))
            const atEnds = group.members.filter((member) => barX.get(member) === x1 || barX.get(member) === x2)
            add('sibling', x1, y, x2, y, {
                dotted: true,
                inferred: atEnds.every((member) => group.inferred.has(member)),
                steps: across,
            })
        })

        for (const member of group.members) {
            const x = centreOf(member)
            if (onBar.includes(member)) {
                add('sibling', x, y, x, topOfNode(member), style(member))
                continue
            }
            const from = barX.get(member)
            add('sibling', from, y, from, strayY, style(member))
            add('sibling', from, strayY, x, strayY, style(member))
            add('sibling', x, strayY, x, topOfNode(member), style(member))
        }
    }

    // A line routed above the top row must still land on the canvas.
    const highest = Math.min(...links.flatMap((link) => [link.from.y, link.to.y]), top)
    const lift = Math.max(0, o.padding / 2 - highest)
    let fullHeight = height
    if (lift) {
        for (const spot of position.values()) spot.y += lift
        for (const link of links) {
            link.from.y += lift
            link.to.y += lift
        }
        fullHeight = Math.max(height, Math.max(...[...position.values()].map((spot) => spot.y)) + h + o.padding)
    }

    const laidOut = [...nodes.values()].map((node) => ({
        id: node.id,
        x: position.get(node.id).x,
        y: position.get(node.id).y,
        w,
        h,
        kind: node.kind,
        generation: position.get(node.id).row,
    }))

    const rowsWithPeople = [...new Set(laidOut.map((node) => node.generation))].sort((a, b) => a - b)
        .map((generation) => ({ generation, y: laidOut.find((node) => node.generation === generation).y, h }))

    return { width, height: fullHeight, nodes: laidOut, links, rows: rowsWithPeople }
}
