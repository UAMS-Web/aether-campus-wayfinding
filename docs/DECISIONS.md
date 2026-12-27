# Decision log

The canonical record of **why** this repository is the way it is: the reasoning and the **rejected alternatives** behind decisions that have closed. It is the guard against silently relitigating a settled decision.

**Consult it before acting.** Before proposing a change, reopening a question, or picking an approach, check here first: the path under consideration may already be a decided-and-recorded one, or an explicitly rejected one. If it is, follow the record (or make the case to revisit it); do not quietly re-decide.

**When a seam closes, record the verdict in both places.** Capture the *what*, *why* and rejected alternatives **here** (the cross-ticket index) **and** in the GitHub issue's `## Decision` section (the per-ticket record), keeping the two in sync. This file does not replace the issue tracker, which stays the system of record for a single ticket's status.

See the [`design-decision-forks`](../.claude/rules/design-decision-forks.md) rule for how a fork is surfaced and driven to resolution before its verdict lands here.

## How to add an entry

Oldest first, one entry per closed decision, so **a new entry is appended to the end of the file**. Keep it terse; the issue carries the depth. Each entry is preceded by exactly one blank line, which `.claude/skills/decision-log/scripts/check-decision-log-order.mjs` enforces along with the date order. The file is marked `merge=union` in `.gitattributes`, so two branches that each append an entry merge without a conflict.

```markdown
## YYYY-MM-DD: <short decision title> (<#issue or area>)

**Decision.** <what was decided, in a sentence or two>

**Why.** <the reasoning that settled it>

**Rejected.** <the alternatives considered, and why each lost>

**Companion.** <link to the GitHub issue holding the full reasoning>
```

---

## 2026-12-05: A template repository skips the wiki currency check (#134)

**Decision.** `publish-wiki.yml` runs `check-wiki-current.mjs` before publishing, except where `github.event.repository.is_template` is true.

**Why.** The template's `docs/wiki/` pages are skeletons that hold placeholder text on purpose, so the check would fail every publish there. A generated repository is not a template, so its copy of the workflow runs the check with no edit. If the field were ever absent from the event, the check would run, which fails the publish and leaves the wiki as it was.

**Rejected.** A condition on the repository name: a rename of the template's name through a generated repository's files could carry the skip into it. Filling in the skeletons so that they pass: the placeholder text is what an add-on replaces. Removing the step from the template's copy: the add-ons would not inherit it.

**Companion.** `UAMS-Web/statamic-addon-template#134`.

## 2026-12-14: The `statamic/cms` floor is `^6.43.2` (#197)

**Decision.** `composer.json` requires `statamic/cms` `^6.43.2`, as every repository of the organization does.

**Why.** `uams-web/patches-statamic-cms` pins an exact 6.43 release and the version in use is 6.43 or later. Under `^6.35`, only the `Compatibility (lowest statamic/cms)` job installed the older releases, resolving to the oldest one the constraint allowed; every other job and `composer.lock` ran 6.43.

**Rejected.** Keeping `^6.35`: it promised compatibility with 6.35 through 6.42, which only the lowest-version job installed and no site of the organization runs, while the patched and deployed releases are 6.43 or later.

**Companion.** `UAMS-Web/statamic-addon-template#197`.

## 2026-12-14: Pest also runs on Windows (#201)

**Decision.** The chain's `pest` job runs on `windows-latest` as well as `ubuntu-latest` (`windows-jobs: pest`). No job runs on macOS, and every other job stays on Linux. Add-ons already generated from the template keep their own workflow.

**Why.** Two failures of parallel Pest workers happen only on Windows (`UAMS-Web/aether-logo-list#89`, `UAMS-Web/aether-multisite-forms#126`), and Ubuntu cannot reproduce either.

**Rejected.** Linux only, which leaves both guards untested where they matter. Windows and macOS legs: no failure that only macOS shows is on record.

**Companion.** `UAMS-Web/statamic-addon-template#201`.

## 2026-12-23: Started from the add-on template at `1c96701` (#1)

**Decision.** This repository started from `UAMS-Web/statamic-addon-template` at `1c96701`, as the package `uams-web/aether-campus-wayfinding` with the namespace `UAMSWeb\Aether\CampusWayfinding`. It keeps the template's copy of the synced files until its first sync (`UAMS-Web/uams-claude-skills#1295`). It has no `LICENSE`, and `composer.json` has no `license` field. The template's decisions above came with it and still hold here.

**Why.** "Use this template" copies the template's default branch with no history, so this entry and the first commit's `Created from` line are the only record of the revision. The license waits on the general decision from UAMS legal in `UAMS-Web/uams-statamic#261`. The namespace follows the template's rule that every Aether add-on sits under `UAMSWeb\Aether\`, with no family level because no other package shares one with this add-on.

**Rejected.** Copying synced files from a newer template or another add-on by hand: the sync delivers them, and a hand copy fails the synced-files check. Copying a license from an existing add-on: legal has not decided which license applies.

**Companion.** `UAMS-Web/aether-campus-wayfinding#1`.

## 2026-12-23: Campus wayfinding is its own add-on (#4)

**Decision.** Campus wayfinding (the place directory, outdoor routes, floor plans and QR start points) ships as its own package, `uams-web/aether-campus-wayfinding`. It requires `uams-web/aether-campus` and `uams-web/aether-page-builder`, below `1.0`. It refers to buildings by their `aether-campus` handle and copies no class, config key or handle from that add-on.

**Why.** Every site that needs wayfinding gets it from one versioned package instead of carrying a copy. Buildings already have an owner in `aether-campus`, so a second copy of them would drift. The page builder is required because the add-on's blocks are to register through its `BlockRegistry`, and that registry is the page builder's.

**Rejected.** Adding wayfinding to `aether-campus`: that add-on holds facility data and its resolvers, and sites that need the data but not the maps would install the maps too. Adding it to `aether-map-embeds`: that add-on is a purpose-neutral map of one point, and routes, floor plans and a directory are not that.

**Companion.** `UAMS-Web/aether-campus-wayfinding#4`.

## 2026-12-23: The add-on is MIT licensed (#4)

**Decision.** The add-on is licensed under MIT: a `LICENSE` file with the MIT text and the copyright holder "UAMS Web Services" (#30), and `"license": "MIT"` in `composer.json`. This replaces the "no license" part of the 2026-12-23 entry for #1.

**Why.** The operator chose MIT on 2026-12-23, matching the license the other Aether add-ons already ship, so the package can be submitted to Packagist with a declared license.

**Rejected.** Waiting for the general decision from UAMS legal in `UAMS-Web/uams-statamic#261`: the operator chose not to wait. If that decision names another license, this entry is replaced.

**Companion.** `UAMS-Web/aether-campus-wayfinding#4`, `UAMS-Web/aether-campus-wayfinding#30`.

## 2026-12-23: Routes come from an owned graph computed in PHP (#8)

**Decision.** Outdoor routes, and later indoor ones, are calculated by the add-on in PHP over its own graph of nodes and weighted edges, held as content (option B). No routing service and no database extension is involved.

**Why.** Only a graph the add-on owns can carry elevator-only routes, closed paths and indoor links in the same model as outdoor routes, so one model serves every phase, and it needs no external service to run or pay for. The cost is that campus paths must be authored and kept correct; who does that is a separate decision.

**Rejected.** A, a hosted or self-hosted routing service such as OpenRouteService, Valhalla or OSRM: indoor data on OpenStreetMap is thin, so the indoor phase would need its own graph anyway, and it adds a service to run or pay for. C, the graph shipped as JSON and routed in the browser: a large campus makes a large download, and the routing logic runs on phones. D, pgRouting: it needs PostgreSQL, which a typical Statamic host does not have.

**Companion.** `UAMS-Web/aether-campus-wayfinding#8`.

## 2026-12-23: The map draws vector tiles from a PMTiles file with MapLibre GL JS (#9)

**Decision.** The campus map is vector tiles in a single PMTiles file on static storage, drawn in the browser with MapLibre GL JS (option B). The place directory and the text description of a route stay the non-map way to use the add-on, and the map view carries a text alternative.

**Why.** Vector tiles let the map switch floors by showing and hiding layers, a PMTiles file costs nothing per request because static storage serves it, and the map data stays under the owner's control. Assumed, not checked: vector base map data for the campus exists to build the file from.

**Rejected.** A, raster tiles with Leaflet: no floor switching, and the public OpenStreetMap tile server is not meant for high traffic. C, vector tiles from a third-party host: a recurring cost, keys to manage, and lock-in. Considered afterwards, from each format's documented behavior rather than a measurement: MBTiles holds the same tiles in a SQLite file that a browser cannot read from static storage, so it needs a tile server (it remains a likely build step, since tools convert it to PMTiles); Cloud Optimized GeoTIFF is raster imagery, without crisp vector zoom or per-floor layers; FlatGeobuf is a vector format without tiles that MapLibre does not read natively, and it would compete with GeoJSON for the floor plan and routing data, not with PMTiles for the base map.

**Companion.** `UAMS-Web/aether-campus-wayfinding#9`.

## 2026-12-23: Floor plans start as hand-traced GeoJSON, later from facilities exports (#10)

**Decision.** For the first buildings, a small team hand-traces rooms and corridors as GeoJSON over the existing PDF floor plans, in the format the map already reads (option B). The planned long-term source is facilities' CAD or BIM exports converted to GeoJSON (option A), once facilities can supply them; that changes where the file comes from, not how the map reads it.

**Why.** Traced GeoJSON gives the map real geometry now, without waiting on exports, and that geometry can feed the routing graph and generate the text a screen reader needs. Moving to exports later keeps the data current with the buildings without changing the add-on.

**Rejected.** C, an image or PDF per floor: it has no geometry, so it can feed neither routing nor an accessible text description. D, a vendor mapping service: cost, lock-in and licensing, against the decision to own the routing graph.

**Companion.** `UAMS-Web/aether-campus-wayfinding#10`.

## 2026-12-24: The routing graph is a GeoJSON file of walkways the host provides (#12)

**Decision.** The walkways routes follow are a GeoJSON `FeatureCollection` of `LineString` and `MultiLineString` features, one walkway each, drawn to meet at shared points, with optional `name`, `steps`, `surface` and `closed` properties. The host names the file in `routing.paths`; it never ships with the add-on. Where walkways meet is a node, each straight stretch an edge.

**Why.** It is the format the hand-traced floor plans already use (#10), so the same editors draw both, and indoor corridors can later join the same graph. The data stays the site's own and out of this public repository. A wrong-typed property is an error, so a walkway with steps is never read as step-free.

**Rejected.** A, a collection in this add-on with one entry per segment: the Control Panel cannot draw a line, so every coordinate would be typed by hand. C, separate node and edge collections: the most explicit, and the heaviest to keep consistent. Accepted cost of the choice: the walkways are not edited field by field in the Control Panel.

**Companion.** `UAMS-Web/aether-campus-wayfinding#12`.

## 2026-12-24: Floor plans are add-on pages at fixed addresses, from uploaded GeoJSON files (#14)

**Decision.** A building's floor plans are a page the add-on serves through `Route::statamic()` in the site's layout, at `/campus/buildings/{building}` and `/campus/buildings/{building}/floors/{floor}` (the prefix is configurable), rendered by a `{{ campus_floor_plans }}` tag that templates can also use (option A). A floor's plan is a `.geojson` file in an `assets` field, in the asset container the host names in `floor_plans.container`, and is drawn on the page as an inline SVG (option A).

**Why.** A fixed address gives every building and floor a deep link that other pages and the QR start points (#15) can build without knowing which page an editor placed a block on. An uploaded file is the format the tracers already produce (#10), keeps the site's plan data out of this repository, and can be replaced by a facilities export later without changing the add-on. Drawing the plan as SVG on the server keeps floor plans static, as Phase 1 asks, with no map library and no tiles.

**Rejected.** B, a block editors place on a page: each site would choose its own address, so deep links could not be built by rule, and a building could end up with two pages or none. B, the GeoJSON pasted into a code field: editors would handle raw JSON in the Control Panel, and large plans would sit in the entry's content file.

**Companion.** `UAMS-Web/aether-campus-wayfinding#14`.

## 2026-12-25: Indoor routing goes ahead, one building at a time; no beacon positioning yet (#54)

**Decision.** Go on Phase 2 slices 2.1 to 2.6 of [`INDOOR-ROUTING.md`](INDOOR-ROUTING.md) (#55 to #60), one building at a time, starting with a building whose indoor data someone has committed to draw and keep. Slice 2.7, the dead-reckoning spike (#61), waits until slices 2.1 to 2.5 are in use. No-go on Phase 3 (positioning without asking the person) while the campus has no native app. Which building is drawn first, and by whom, is not decided; that is settled when the first slice starts.

**Why.** Phase 2 is what gives step-free routes inside buildings, and its larger cost is the indoor data, so a building is drawn only where someone will keep it. QR anchors answer "where am I" with no permission prompt and no drift, so the spike is worth running only once indoor routes are in use. A browser cannot read beacons or Wi-Fi, so the add-on cannot deliver Phase 3.

**Rejected.** Holding every slice until a building has an owner. A no-go on both phases: no step-free indoor routes would be built.

**Companion.** `UAMS-Web/aether-campus-wayfinding#54`.

## 2026-12-25: The web team owns floor plan updates; the facilities export question is asked after the pilot (UAMS-Web/uams-operations#304)

**Decision.** The web team owns updates to the hand-traced floor plans now. Whether facilities will supply CAD or BIM exports, and under what licensing terms, is asked after the pilot (`UAMS-Web/uams-operations#301`) reports, with its findings in hand. Until answered it is recorded as unknown, with the person asked named, on `UAMS-Web/uams-operations#364`.

**Why.** Hand-traced plans drift from the building unless someone owns updating them, and the web team is the party that can start now. Moving to exports needs facilities' agreement and may involve drawing licensing, and the pilot shows what an export would have to supply.

**Rejected.** Facilities owning updates now. Waiting for the pilot before deciding ownership.

**Companion.** `UAMS-Web/uams-operations#304`.

## 2026-12-25: The web team applies campus path data edits, from reports by a facilities contact (UAMS-Web/uams-operations#302)

**Decision.** The web team applies edits to the campus path data. Facilities names one contact who reports path closures, openings and changes; that contact is the source of truth for what changed. The contact reports each change to the web team by email, and the web team applies it as a reviewed edit. The contact also reviews the whole path data once each semester.

**Why.** An owned routing graph is only as good as its nodes and edges, and a path that closes or opens changes what a route may say. One named contact gives the web team a single source for what changed, and email needs no GitHub account or habit from facilities staff. Reports keep a closed path off the map between reviews, and the semester review catches changes nobody reported.

**Rejected.** The web team owning edits with no named facilities contact. Facilities editing the data itself. The contact opening a ticket in the add-on's repository, which needs a GitHub account and habit. A scheduled review only, because a closed path could stay on the map until the next review.

**Open.** The facilities contact is not yet named (by role, not a person). The shared mailbox that receives the reports is not recorded. Whether once a semester is often enough is a number to adjust after the first review.

**Companion.** `UAMS-Web/uams-operations#302`.

## 2026-12-25: The PMTiles file is built and published by a workflow in this repository (UAMS-Web/uams-operations#303)

**Decision.** A workflow in this public repository builds the PMTiles file and publishes it, from GitHub Pages or a release, so no deployment key is needed. The build reruns when the campus data changes. The file's address is a setting everywhere that reads it, including the mobile app, and is never written into code. Only simplified, traced geometry is ever committed to this public repository, never raw facilities drawings.

**Why.** Publishing from the repository needs no key that a person must create and keep, and an automated build leaves no hand-built file to go stale. The two rules make a later switch to the existing UAMS web server or another team's storage a small change.

**Rejected.** An automated build served from a third-party CDN. A person building locally and uploading by hand. For now, the existing UAMS web server, which needs a deployment key a person creates, and another UAMS team's storage, whose team and capabilities are unknown.

**Open.** Whether the chosen publishing route serves the file with partial (range) requests is unmeasured, and it is measured before the build step is written. The build step's inputs and trigger are recorded when it is written.

**Companion.** `UAMS-Web/uams-operations#303`.

## 2026-12-25: The add-on ships a generic PMTiles builder, written in PHP (#108)

**Decision.** This supersedes the 2026-12-25 entry "The PMTiles file is built and published by a workflow in this repository". The add-on builds a PMTiles file and publishes nothing: a site's data and publishing live in its host application or its own operations repository, which calls the builder. The entry point is `php artisan aether-campus-wayfinding:build-tiles <inputs...> --output=<file>`, with `--min-zoom` (10) and `--max-zoom` (16). Its inputs are GeoJSON `FeatureCollection` files of points, lines and polygons, one layer each; its output is a version 3 PMTiles file of gzipped vector tiles. It needs PHP and its `zlib` extension, and no other tool. The file's address stays in the site's map style, which `map.style_url` names.

**Why.** The add-on serves any campus, so one campus's data and publishing do not belong in it. Writing the two formats in PHP runs wherever the site runs, on macOS and Windows alike, and is tested without installing anything; the browser test reads a built file with the libraries the map uses.

**Rejected.** Calling `tippecanoe`, which every site would have to install and which has no native Windows build. Calling Planetiler, which needs Java. A PHP package for either format, which adds a dependency. Accepted cost: no line simplification or feature dropping at low zooms, which campus-sized data does not need.

**Companion.** `UAMS-Web/aether-campus-wayfinding#108`, `UAMS-Web/uams-operations#366`.

## 2026-12-26: Other packages supply their own places to the directory (#132, #135)

**Decision.** The place directory has an extension point, `PlaceSources`, through which another package registers a source of places. `uams-web/aether-clinical` supplies its clinical locations that way, and this add-on gains no dependency on it. A supplied place that names a campus building is listed once, under the building's id, with the supplied name and web page and the building's entrances and point; the supplied identifier also finds it. A supplied place is found by its name only.

**Why.** A clinical location can take its building, floor and entrance from its parent location, and `aether-clinical` owns those rules. Keeping the building's id as the one listed keeps links, QR codes, beacons and floor plans working without a second lookup in each.

**Rejected.** Reading `clinical_locations` here, a second copy of those rules that could drift and lead a patient to the wrong door. The host site supplying the places, which puts the connection in site code. Listing a building under the supplied identifier, which would change the ids that the places, beacons and anchors endpoints already give.

**Companion.** `UAMS-Web/aether-clinical#340`, `UAMS-Web/aether-campus-wayfinding#136`.
