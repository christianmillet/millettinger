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
