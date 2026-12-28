import './campus-directory.css'
import { searchesInPlace, searchQuery } from './campus-directory/search.js'

// The place directory's search, in place (UAMS-Web/aether-campus-wayfinding#7). Without this
// script the form submits as a plain GET and the server answers with the filtered page. With it,
// the form fetches that same page, puts its results in place of these, and sets the status text,
// whose region (role="status") announces the new count. The address follows each search, so the
// back button returns to the one before; a search that cannot be fetched submits as a page load.

/**
 * Enhance one directory.
 *
 * @param {HTMLElement} root The directory's section.
 */
function enhance(root) {
    const form = root.querySelector('[data-campus-directory-form]')
    const status = root.querySelector('[data-campus-directory-status]')
    const results = root.querySelector('[data-campus-directory-results]')
    if (!form || !status || !results) {
        return
    }

    // How many searches were asked for, so only the latest one's answer is used
    let asked = 0

    /**
     * Fetch the page for an address and show its results here.
     *
     * @param {string} url The address to fetch.
     * @param {boolean} traversed Whether the back or forward button asked, so every field follows the address.
     * @returns {Promise<boolean|null>} Whether the results were shown, or null when a later search has taken this one's place.
     */
    async function show(url, traversed = false) {
        const question = ++asked
        root.setAttribute('aria-busy', 'true')
        try {
            const response = await fetch(url, { headers: { Accept: 'text/html' } })
            const html = response.ok ? await response.text() : null
            if (question !== asked) {
                return null
            }
            if (html === null) {
                return false
            }
            // Find this directory in the page by its place among the page's directories
            const page = new DOMParser().parseFromString(html, 'text/html')
            const index = [...document.querySelectorAll('[data-campus-directory]')].indexOf(root)
            const fresh = page.querySelectorAll('[data-campus-directory]')[index]
            const freshResults = fresh?.querySelector('[data-campus-directory-results]')
            const freshStatus = fresh?.querySelector('[data-campus-directory-status]')
            const freshForm = fresh?.querySelector('[data-campus-directory-form]')
            if (!freshResults || !freshStatus || !freshForm) {
                return false
            }

            // Take the new results and form, keeping what is being typed unless the address went back or forward
            results.replaceChildren(...freshResults.childNodes)
            syncForm(form, freshForm, !traversed)

            // Clear the status first, so the same count said twice is announced again
            status.textContent = ''
            window.setTimeout(() => {
                if (question === asked) {
                    status.textContent = freshStatus.textContent
                }
            }, 100)

            return true
        } catch {
            return question === asked ? false : null
        } finally {
            if (question === asked) {
                root.removeAttribute('aria-busy')
            }
        }
    }

    form.addEventListener('submit', async (event) => {
        if (!searchesInPlace(event)) {
            return
        }
        event.preventDefault()
        const url = new URL(form.action || window.location.href, window.location.href)
        url.search = searchQuery(new FormData(form))
        const shown = await show(url.href)
        if (shown) {
            window.history.pushState({ campusDirectory: true }, '', url.href)
        } else if (shown === false) {
            window.location.assign(url.href)
        }
    })

    root.addEventListener('click', async (event) => {
        const link = event.target instanceof Element ? event.target.closest('[data-campus-directory-clear]') : null
        if (!link || !searchesInPlace(event)) {
            return
        }
        event.preventDefault()
        const shown = await show(link.href)
        if (shown) {
            window.history.pushState({ campusDirectory: true }, '', link.href)
            form.querySelector('input[name="q"]')?.focus()
        } else if (shown === false) {
            window.location.assign(link.href)
        }
    })

    window.addEventListener('popstate', () => {
        show(window.location.href, true).then((shown) => {
            if (shown === false) {
                window.location.reload()
            }
        })
    })
}

/**
 * Bring the form in line with the page fetched: each field's value, and the
 * "Show every place" link, which appears only while the list is narrowed.
 *
 * @param {HTMLFormElement} form The form on the page.
 * @param {Element} fresh The form fetched.
 * @param {boolean} keepFocused Whether the field that has focus keeps its words.
 */
function syncForm(form, fresh, keepFocused) {
    for (const field of form.querySelectorAll('input[name], select[name]')) {
        const match = fresh.querySelector(`[name="${field.name}"]`)
        if (match && !(keepFocused && field === document.activeElement)) {
            field.value = match.value
        }
    }
    const actions = form.querySelector('.campus-directory__actions')
    const freshActions = fresh.querySelector('.campus-directory__actions')
    if (actions && freshActions && !actions.contains(document.activeElement)) {
        actions.replaceChildren(...freshActions.childNodes)
    } else if (actions && freshActions) {
        actions.querySelector('[data-campus-directory-clear]')?.remove()
        const clear = freshActions.querySelector('[data-campus-directory-clear]')
        if (clear) {
            actions.append(clear)
        }
    }
}

for (const root of document.querySelectorAll('[data-campus-directory]')) {
    enhance(root)
}
