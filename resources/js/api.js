// Small JSON calls for the album's viewer (hearts, comments, hiding), so the
// photo stays on screen while people react. Laravel checks the XSRF cookie.
function xsrf() {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)
    return match ? decodeURIComponent(match[1]) : ''
}

export async function api(method, url, body = null) {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrf(),
        },
        body: body ? JSON.stringify(body) : null,
    })
    if (!response.ok) {
        throw new Error(`Request failed (${response.status})`)
    }
    return response.status === 204 ? null : response.json()
}

// One file, with Laravel's own words for what was wrong when it's refused.
export async function upload(url, fields) {
    const body = new FormData()
    Object.entries(fields).forEach(([k, v]) => { if (v !== null && v !== undefined) body.append(k, v) })
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf() },
        body,
    })
    if (response.ok) return response.json()
    if (response.status === 413) throw new Error('This one is too big for the site to take.')
    const said = await response.json().catch(() => null)
    throw new Error((response.status === 422 && (Object.values(said?.errors ?? {})[0]?.[0] || said?.message)) || 'It didn’t go through.')
}
