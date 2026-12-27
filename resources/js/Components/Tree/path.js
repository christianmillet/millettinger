// The way back from anyone on the chart to the person it is centred on: the
// people and lines between them, for the hover highlight, and the sentence
// that says it ("Your cousin, through Jon").

import { buildModel, firstName, idOf } from './model.js'

/** The root's own people: a path that passes one of them is "through" them. */
const IMMEDIATE = ['parent', 'sibling', 'spouse', 'child']

/**
 * The shortest chain of lines from a person to the root.
 *
 * @returns {{ nodes: Array<number|string>, steps: string[] }|null} null when there is no way back
 */
export function relationPath(graph, fromId, model = buildModel(graph)) {
    const from = idOf(fromId)
    const { adjacency, root } = model
    if (!adjacency.has(from) || !adjacency.has(root)) {
        return null
    }

    const came = new Map([[from, null]])
    const queue = [from]
    while (queue.length && !came.has(root)) {
        const id = queue.shift()
        for (const { to, step } of adjacency.get(id)) {
            if (!came.has(to)) {
                came.set(to, { from: id, step })
                queue.push(to)
            }
        }
    }
    if (!came.has(root)) {
        return null
    }

    const nodes = [root]
    const steps = []
    for (let id = root; came.get(id); id = came.get(id).from) {
        steps.unshift(came.get(id).step)
        nodes.unshift(came.get(id).from)
    }

    return { nodes, steps }
}

/**
 * Who a path to the root runs through: the first person after the start who
 * is the root's parent, sibling, spouse or child, else the last person before
 * the root. Nobody when the start is next to the root, or when an unnamed slot
 * standing right beside the root comes first (a nephew whose parent never
 * came here is simply "your nephew", not "through" the grandparents above).
 */
export function throughPerson(model, path) {
    const root = model.root
    const nextToRoot = new Set((model.adjacency.get(root) || []).map((link) => link.to))
    let last = null

    for (const id of (path?.nodes || []).slice(1, -1)) {
        const node = model.nodes.get(id)
        if (node?.kind === 'placeholder') {
            if (nextToRoot.has(id) || idOf(node.data?.attach?.id) === root) {
                return null
            }
            continue
        }
        if (IMMEDIATE.includes(node?.data?.relation) || nextToRoot.has(id)) {
            return node.data
        }
        last = node?.data ?? last
    }

    return last
}

/**
 * The tooltip line: "Your cousin, through Jon" to the root's owner,
 * "Beth’s cousin, through Jon" to anyone else, "Perhaps your cousin…" for a
 * guess. Empty for the root, an unnamed slot, or someone with no relation.
 */
export function relationSentence(graph, personId, model = buildModel(graph)) {
    const id = idOf(personId)
    const node = model.nodes.get(id)
    const rootNode = model.nodes.get(model.root)
    if (!node || node.kind !== 'person' || id === model.root || !rootNode) {
        return ''
    }
    const relation = String(node.data.relation_label || '').trim().toLowerCase()
    if (!relation) {
        return ''
    }

    const owner = rootNode.data.relation_label === 'You'
    const rootFirst = rootNode.data.first || firstName(rootNode.data.name)
    const whose = owner ? 'your' : rootFirst ? `${rootFirst}’s` : 'their'
    // A sibling, parent, child or spouse is simply that; "through" is for the
    // relations that need a route explained.
    const through = IMMEDIATE.includes(node.data.relation) ? null : throughPerson(model, relationPath(graph, id, model))
    const line = `${node.data.inferred ? 'perhaps ' : ''}${whose} ${relation}${through ? `, through ${through.first || firstName(through.name)}` : ''}`

    return line.charAt(0).toUpperCase() + line.slice(1)
}
