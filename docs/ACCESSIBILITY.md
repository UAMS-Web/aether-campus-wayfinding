# Accessibility checks

Accessibility is the add-on's headline requirement, so it is checked, not assumed. Its target is WCAG 2.2 at level AA. [`WCAG-CONFORMANCE.md`](WCAG-CONFORMANCE.md) lists every criterion against the view that meets it, and any known gap.

There are two kinds of check:

- the browser tests, which run on every pull request;
- a manual pass, for what automation cannot see.

## The public views

| View | Rendered by | Browser page |
| --- | --- | --- |
| Place directory | `{{ campus_directory }}`, `/campus/directory` | `campus/directory/` |
| A place's page | `{{ campus_directory:place }}`, `/campus/directory/{place}` | `campus/directory/poi-pharmacy/` |
| Campus map block | `{{ campus_map }}` | `map.html`, `list.html` |
| Route description | `{{ campus_map }}` with walkways | `route.html`, `route-list.html` |
| Floor plans | `/campus/buildings/{building}/floors/{floor}` | `campus/buildings/building-1/floors/level-1/` |
| QR code start point page | `/campus/at/{code}` | `campus/at/k7m2p9qx/`, `campus/at/zzzzzzzz/` |

`tests/Browser/CampusMapPagesTest.php` writes each page from the add-on's own output over seeded fixtures. The pages carry no host theme, so a host's styles can change what is measured here; the manual pass on a host covers that.

## What the browser tests check

`npm run test:browser` runs them, and so does the `Browser tests` job in CI.

| Check | Where | Criteria |
| --- | --- | --- |
| No serious or critical finding from axe-core, with every view in the state a visitor reaches it in (a route shown, a route refused, a search with no result) | `accessibility.spec.js`, and the directory's in `campus-directory.spec.js` | Many: those axe-core tests, such as 1.1.1, 1.3.1, 1.4.3, 4.1.2 |
| A main task completed from the keyboard alone, with every Tab stop showing a focus outline, or a ring it does not have without focus, and the target reached within a bound, so there is no trap. Each view has one such test; the older keyboard tests check order and behavior, not the outline. | `tabTo()` in `support/accessibility.js`, used in each view's spec | 2.1.1, 2.1.2, 2.4.7 |
| No horizontal scrolling at 320 CSS pixels wide (a 1280-pixel window at 400 percent zoom), on each browser page as first loaded and on both route pages with a route shown | `accessibility.spec.js` | 1.4.10 |
| No text clipped under the 1.4.12 spacing (line height 1.5, letter spacing 0.12, word spacing 0.16, paragraph spacing 2), on each browser page as first loaded | `accessibility.spec.js` | 1.4.12 |
| The start point page's links and the map's attribution link are at least 24 by 24 CSS pixels, at 320 and 1280 pixels wide | `anchor.spec.js` | 2.5.8 |
| Status messages announced through `role="status"` | `campus-directory.spec.js`, `campus-route.spec.js`, `floor-plans.spec.js` | 4.1.3 |

Each check was shown to fail on a planted defect before it was trusted:
- an image with no text alternative on the start point page failed the scan (`image-alt`);
- a stylesheet removing the focus outline failed the keyboard test;
- a 600-pixel-wide line failed the reflow check;
- a fixed-height box of wrapping text failed the spacing check.

## The manual pass

Run it before a release that changes a view's markup, styles or scripts, and once on a host with its real theme. Record each pass on the pull request or issue: the date, the browser and its version, the screen reader and its version, and the result per item.

Each item names what to do and what to expect. An item that fails gets an issue, which [`WCAG-CONFORMANCE.md`](WCAG-CONFORMANCE.md) then names as a gap.

### 1. Screen reader, on two common readers

Use NVDA with Firefox or Chrome on Windows, and VoiceOver with Safari on macOS or iOS. On every view:

- **Directory.**
  - Search by name. Expect the result count to be read once, with focus kept in the form.
  - Open a place. Expect its name to be read as the page's main heading, and its facts as name and value pairs.
- **Campus map.**
  - Move through the list. Expect each place's name, and expect `Show ... on the map` to say which place it shows.
  - Move to a marker. Expect its name and category.
  - Select a place. Expect "Selected ..." to be read.
- **Route.**
  - Choose both places by their labels and ask for a route. Expect "Route found." with the summary, read once.
  - Expect the steps to read as a numbered list.
  - Ask for a route that cannot be found. Expect the message to be read.
- **Floor plans.**
  - Expect the plan image's text alternative to name the floor and building.
  - Switch floors. Expect "Showing ..." to be read, and the new floor's places as a list.
- **QR code start point page.**
  - Expect "You are at ..." as the heading.
  - Expect the route form to start at that place.
  - For an unknown code, expect the plain notice and the directory link.

### 2. Zoom to 400 percent

Set a 1280-pixel window to 400 percent page zoom, then separately set text-only zoom to 200 percent.

- Expect each view to read without scrolling sideways, apart from the map itself.
- Expect no text to be cut off or overlapped.
- Expect every control to stay usable.

### 3. Reduced motion

Turn on the operating system's reduce-motion setting.

- Select places and ask for routes. Expect the map to move without a long animation.
- Expect nothing on any view to move on its own.

### 4. Target size

With a pointer, and on a phone, expect every control to be at least 24 by 24 CSS pixels, or spaced so that a 24-pixel circle centered on it touches no other target. The browser pages were measured for this on 2026-12-25, and the two that failed were fixed (#82). A host's theme can change the result, so measure there too.

### 5. Text spacing

Apply the spacing in the table above with a bookmarklet or a user stylesheet, on the host's theme. Expect no text to be cut off or overlapped.

### 6. What none of the above reaches

- **Non-text contrast (1.4.11).**
  - Expect each of these to stand out against what is next to it at 3 to 1 or more: control borders, the focus outline, the markers, the selected marker, the route line, and the floor plan's lines.
  - The host's map style draws the map itself, so measure it with the host's style.
- **Focus not obscured (2.4.11).**
  - On the host, with its header and any sticky bars, Tab through every view. Expect focus never to rest on something out of sight.
  - The browser tests cover markers outside the map's view (#81).
- **Map style contrast.** Expect the host's map style to give its labels 4.5 to 1 against what is behind them.
