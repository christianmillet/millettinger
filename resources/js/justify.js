// Lays photos out in tight rows that fill the width, each at its own shape:
// tall and wide photos sit side by side at the same row height, nothing is
// cropped to a square. The last row keeps the target height, left-aligned.
export function justify(items, width, target = 220, gap = 4) {
    const rows = []
    if (!width || !items.length) return rows

    let row = []
    let ratios = 0
    for (const item of items) {
        const ratio = item.w && item.h ? Math.min(Math.max(item.w / item.h, 0.4), 3) : (item.kind === 'video' ? 16 / 9 : 1.5)
        row.push({ item, ratio })
        ratios += ratio
        const height = (width - gap * (row.length - 1)) / ratios
        if (height <= target) {
            rows.push({ height, tiles: row.map((t) => ({ ...t, width: t.ratio * height })) })
            row = []
            ratios = 0
        }
    }
    if (row.length) {
        const height = Math.min(target, (width - gap * (row.length - 1)) / ratios)
        rows.push({ height, tiles: row.map((t) => ({ ...t, width: t.ratio * height })), last: true })
    }
    return rows
}
