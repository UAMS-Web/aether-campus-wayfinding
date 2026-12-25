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

    /**
     * Fetch the page for an address and show its results here.
     *
     * @param {string} url The address to fetch.
     * @returns {Promise<boolean>} Whether the results were shown.
     */
    async function show(url) {
        root.setAttribute('aria-busy', 'true')
        try {
            const response = await fetch(url, { headers: { Accept: 'text/html' } })
            if (!response.ok) {
                return false
            }
            // Find this directory in the page by its place among the page's directories
            const page = new DOMParser().parseFromString(await response.text(), 'text/html')
            const index = [...document.querySelectorAll('[data-campus-directory]')].indexOf(root)
            const fresh = page.querySelectorAll('[data-campus-directory]')[index]
            const freshResults = fresh?.querySelector('[data-campus-directory-results]')
            const freshStatus = fresh?.querySelector('[data-campus-directory-status]')
            const freshForm = fresh?.querySelector('[data-campus-directory-form]')
            if (!freshResults || !freshStatus || !freshForm) {
                return false
            }

            // Take the new results and form, keeping the field that has focus as it is
            results.replaceChildren(...freshResults.childNodes)
            syncForm(form, freshForm)

            // Clear the status first, so the same count said twice is announced again
            status.textContent = ''
            window.setTimeout(() => {
                status.textContent = freshStatus.textContent
            }, 100)

            return true
        } catch {
            return false
        } finally {
            root.removeAttribute('aria-busy')
        }
    }

    form.addEventListener('submit', async (event) => {
        if (!searchesInPlace(event)) {
            return
        }
        event.preventDefault()
        const url = new URL(form.action || window.location.href, window.location.href)
        url.search = searchQuery(new FormData(form))
        if (await show(url.href)) {
            window.history.pushState({ campusDirectory: true }, '', url.href)
        } else {
            window.location.assign(url.href)
        }
    })

    root.addEventListener('click', async (event) => {
        const link = event.target instanceof Element ? event.target.closest('[data-campus-directory-clear]') : null
        if (!link || !searchesInPlace(event)) {
            return
        }
        event.preventDefault()
        if (await show(link.href)) {
            window.history.pushState({ campusDirectory: true }, '', link.href)
            form.querySelector('input[name="q"]')?.focus()
        } else {
            window.location.assign(link.href)
        }
    })

    window.addEventListener('popstate', () => {
        show(window.location.href).then((shown) => {
            if (!shown) {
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
 */
function syncForm(form, fresh) {
    for (const field of form.querySelectorAll('input[name], select[name]')) {
        const match = fresh.querySelector(`[name="${field.name}"]`)
        if (match && field !== document.activeElement) {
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
