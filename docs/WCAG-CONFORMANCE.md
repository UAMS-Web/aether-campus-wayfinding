# WCAG 2.2 AA conformance

Every WCAG 2.2 success criterion at levels A and AA, against the add-on's public views. 4.1.1 Parsing is left out because WCAG 2.2 removed it. [`ACCESSIBILITY.md`](ACCESSIBILITY.md) describes the views and the checks.

Each criterion has one of three statuses:

- **Supported:** the add-on's views meet it, and the evidence column says how that is known.
- **Not applicable:** the views have nothing the criterion is about, or the host's layout owns it. The add-on renders into the host's page, so the page's language, its navigation and its skip links are the host's.
- **Gap:** not met, or not yet verified, with the issue or manual check that settles it.

Last reviewed 2026-12-25, against the browser pages `tests/Browser/CampusMapPagesTest.php` writes. Those pages carry no host theme. A host's styles can change the result for 1.4.3, 1.4.11, 1.4.12, 2.4.7 and 2.5.8, which the manual pass on a host covers.

| Criterion | Level | Status | Evidence |
| --- | --- | --- | --- |
| 1.1.1 Non-text Content | A | Supported | The floor plan image names its floor and building. Each marker is named with its place and category, and the map canvas is labeled. The axe-core scan is clean on every view. The downloadable QR code SVG, which is not part of the scan, has a title naming the place and address. |
| 1.2.1 Audio-only and Video-only (Prerecorded) | A | Not applicable | No audio or video. |
| 1.2.2 Captions (Prerecorded) | A | Not applicable | No audio or video. |
| 1.2.3 Audio Description or Media Alternative (Prerecorded) | A | Not applicable | No audio or video. |
| 1.2.4 Captions (Live) | AA | Not applicable | No audio or video. |
| 1.2.5 Audio Description (Prerecorded) | AA | Not applicable | No audio or video. |
| 1.3.1 Info and Relationships | A | Supported | Headings, lists (places, steps, floors), labeled fields, and a definition list for a place's facts. The axe-core scan is clean. |
| 1.3.2 Meaningful Sequence | A | Supported | The source order is the reading order: the route form before its result, and the map's controls and map before the list of places. The keyboard tests follow it. |
| 1.3.3 Sensory Characteristics | A | Supported | No instruction refers to shape, position or sound. Route steps give compass directions about the walk, not about the page. |
| 1.3.4 Orientation | AA | Supported | Nothing restricts orientation. Reflow is checked at 320 pixels wide. |
| 1.3.5 Identify Input Purpose | AA | Not applicable | No field collects information about the person. |
| 1.4.1 Use of Color | A | Supported | A selected place has an outline, bold and underlined text. A selected marker is larger, with a thicker border and ring. The current floor is bold and inverted. A route is listed as text as well as drawn. |
| 1.4.2 Audio Control | A | Not applicable | No audio. |
| 1.4.3 Contrast (Minimum) | AA | Supported | The axe-core color contrast rule is clean on every view for the text the add-on draws. Labels drawn into the map come from the host's map style: manual check 6. |
| 1.4.4 Resize Text | AA | Supported | Page zoom: the 320-pixel reflow check. Text-only zoom to 200 percent: manual check 2. |
| 1.4.5 Images of Text | AA | Supported | The add-on draws no text as an image. A floor plan is drawn from its GeoJSON file as a diagram, and its places are also listed as text. |
| 1.4.10 Reflow | AA | Gap | A place or category name of about 45 characters or more makes its list wider than a 320-pixel page, unless the host's styles limit it (#159). Otherwise no browser page scrolls sideways at 320 pixels wide as first loaded, nor either route page with a route shown (`accessibility.spec.js`). A page after a place is selected is not checked. The map itself is two-dimensional content, which the criterion exempts. |
| 1.4.11 Non-text Contrast | AA | Gap | Not yet measured: manual check 6. |
| 1.4.12 Text Spacing | AA | Supported | No text is clipped under the criterion's spacing on any browser page as first loaded (`accessibility.spec.js`). |
| 1.4.13 Content on Hover or Focus | AA | Not applicable | Nothing appears on hover or focus. A place's popup opens only when the place is selected. The zoom buttons' tooltips are the browser's own. |
| 2.1.1 Keyboard | A | Supported | Each view has a test that completes its main task from the keyboard alone. The map pans and zooms with the arrow, plus and minus keys once it has focus. |
| 2.1.2 No Keyboard Trap | A | Supported | The map test tabs through the block and back out both ways. Every keyboard test reaches its target within a bound. |
| 2.1.4 Character Key Shortcuts | A | Supported | The map's single-key shortcuts work only while the map has focus, which the criterion allows. |
| 2.2.1 Timing Adjustable | A | Not applicable | No time limits. |
| 2.2.2 Pause, Stop, Hide | A | Not applicable | Nothing moves, blinks or updates on its own. The map moves only when asked, and briefly. |
| 2.3.1 Three Flashes or Below Threshold | A | Supported | Nothing flashes. |
| 2.4.1 Bypass Blocks | A | Not applicable | The host's layout owns skip links. The block is a region named by its heading, so it can be reached and passed by headings and regions. |
| 2.4.2 Page Titled | A | Supported | Each page the add-on serves passes a title to the layout. A start point page is titled "You are at ...", and a floor page names the floor, updating when the floor changes. |
| 2.4.3 Focus Order | A | Supported | The map test checks that every control is reached, with the toggle before the list. Selecting a place moves focus to its marker and back. |
| 2.4.4 Link Purpose (In Context) | A | Supported | Every link says where it goes: "See the floor plan", "... in the campus directory", "Back to the campus directory". |
| 2.4.5 Multiple Ways | AA | Supported | A place can be found from the directory's search, its category filter, the map block's list and markers, and a QR code. |
| 2.4.6 Headings and Labels | AA | Supported | Fields are labeled "Name or keyword", "From" and "To". Headings name the place, the floor or the route. |
| 2.4.7 Focus Visible | AA | Gap | "Show on the map" moves focus to a marker that can be off the screen (#156), and focus is lost when the map fails after a button press (#157). Otherwise each view has a keyboard test, using `tabTo()`, that checks every Tab stop on its way for a focus outline, or a ring it does not have without focus. |
| 2.4.11 Focus Not Obscured (Minimum) | AA | Supported | After every move of the map, markers outside its view leave the Tab order, and a place's button brings its marker into view before focusing it (`campus-map.spec.js`, #81). The host's layout owns sticky headers that could cover focus: manual check 6. |
| 2.5.1 Pointer Gestures | A | Supported | Pinch zoom has the zoom buttons as a single-pointer alternative. The map is kept north-up and flat: two-finger rotate and tilt, right-drag rotation and Shift-arrow rotation are off (`gestures.test.mjs`, and `campus-map.spec.js` for right-drag and Shift-arrow, #84). |
| 2.5.2 Pointer Cancellation | A | Supported | Every control is a native button or link, or a marker that acts on click, so nothing acts on the down event. |
| 2.5.3 Label in Name | A | Supported | Each control's accessible name is its visible text. Markers, the zoom and move buttons (arrow icons) and the map canvas have no visible text. |
| 2.5.4 Motion Actuation | A | Not applicable | Nothing responds to device motion. |
| 2.5.7 Dragging Movements | AA | Supported | Four buttons beside the zoom buttons move the map north, west, east or south one step per click or tap, and each place's button brings it into view (`campus-map.spec.js`, #83). |
| 2.5.8 Target Size (Minimum) | AA | Supported | The start point page's links and the map's attribution links are at least 24 by 24 pixels, checked at 320 and 1280 pixels wide (`anchor.spec.js`). Every other undersized control meets the spacing exception at those widths, as measured on 2026-12-25. |
| 3.1.1 Language of Page | A | Not applicable | The host's layout sets the page's language. |
| 3.1.2 Language of Parts | AA | Not applicable | The add-on's own text is English. Place names are the host's content. |
| 3.2.1 On Focus | A | Supported | Focus never changes context. A marker or place is selected only by activating it. |
| 3.2.2 On Input | A | Supported | Choosing a place, a category or the step-free option changes nothing until the form's button is pressed. |
| 3.2.3 Consistent Navigation | AA | Not applicable | The host's layout owns site navigation. |
| 3.2.4 Consistent Identification | AA | Supported | The same function has the same name on every view: "Show route", "Show ... on the map", and the directory links. |
| 3.2.6 Consistent Help | A | Not applicable | The host's layout owns help. |
| 3.3.1 Error Identification | A | Supported | A refused route, a missing place, an unreachable endpoint and an unknown code are each described in text (`campus-route.spec.js`, `AnchorPagesTest.php`). |
| 3.3.2 Labels or Instructions | A | Supported | Every field has a label. The start point page says to choose where to go. |
| 3.3.3 Error Suggestion | AA | Supported | Errors say what went wrong and what to do. An unknown place says to choose one from the list. A refused step-free route says why, and links the directory. |
| 3.3.4 Error Prevention (Legal, Financial, Data) | AA | Not applicable | Nothing is submitted that has legal, financial or data consequences. |
| 3.3.7 Redundant Entry | A | Not applicable | No process asks for the same information twice. |
| 3.3.8 Accessible Authentication (Minimum) | AA | Not applicable | No sign-in. |
| 4.1.2 Name, Role, Value | A | Supported | Native controls throughout. The map toggle has `aria-expanded`, and the current place and floor have `aria-current`. The axe-core scan is clean. |
| 4.1.3 Status Messages | AA | Supported | Each of these is announced through `role="status"`, with browser tests: the directory's result count, "Route found." with the summary, the floor change, and a selection on the map. |
