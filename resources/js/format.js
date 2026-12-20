/** "Thursday, December 24 · 5:00 PM", or just the day for all-day events. */
export function when(startsAt, allDay = false) {
    const date = new Date(startsAt)
    const day = date.toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric', year: date.getFullYear() === new Date().getFullYear() ? undefined : 'numeric' })

    return allDay ? day : `${day} · ${date.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' })}`
}

export const answerLabel = { yes: 'Going', no: 'Can’t make it', maybe: 'Maybe', pending: 'Not answered' }

/** "Dec 24" */
export function shortDate(iso) {
    return new Date(iso).toLocaleDateString(undefined, { month: 'short', day: 'numeric' })
}

/** The person's initial, for a face with no picture yet. */
export function initialOf(name) {
    return String(name || '?').trim().charAt(0).toUpperCase()
}
