# Indoor routing and positioning: scope of Phases 2 and 3

**Indoor routing (Phase 2) has since been built.** This text describes the add-on before it, and what was planned. [`INDOOR-AUTHORING.md`](INDOOR-AUTHORING.md) and the README's [route endpoint](../README.md#route-endpoint) section describe it as it is.

This document scopes the work after Phase 1 (#17). Phase 1 covers the place directory, outdoor routes with text directions, static floor plans, and QR anchors for indoor start points. Phase 2 would route people inside buildings, floor to floor. Phase 3 would find where a person is indoors without asking them.

It lists the build slices each phase would need, the data someone must author and keep, what tracking a position means for privacy, and a go or no-go recommendation per phase. **The decision is left to a person**: nothing here starts any build.

Every platform limit below cites its source. The sources were found on 2026-12-24, and the versions named are the ones they list on that date.

## What Phase 1 settles, and what the later phases reuse

- **Routes are computed on the server**, from one walkways file the host keeps: GeoJSON lines with `name`, `steps`, `surface` and `slope` properties (`RoutePlanner`, `PathGraphReader`). The graph's nodes are keyed by latitude and longitude (`PathGraph::key()`), so two points stacked on different floors are one node today.
- **Directions are text first**: `Directions` turns the route into steps with a compass heading, a turn in words and a landmark passed. Every step works without the map.
- **Floor plans are uploaded GeoJSON files**, one per floor, drawn as an inline SVG north up (#14). Each floor has a label, an order and a required text description.
- **Indoor start points are QR anchors** (#15): a code on a wall names the place it stands at, so the person tells the system where they are.

The later phases reuse all four: the same file format extended with floors, the same text-first directions, the same floor plan drawings, and the QR anchor as the dependable way to know where someone is.

## Phase 2: routing inside buildings

### What it needs

1. **An indoor routing graph.** Corridors and rooms become walkway lines with a floor, in the same file or a file per building. The node key gains the floor, so a corridor on Level 2 never joins the one under it on Level 1 just because they share a point.
2. **Vertical transitions.** Stairs, elevators, escalators and ramps join floors. Each is a node, or a short edge, with a kind and the floors it serves. An elevator carries a time cost for waiting, so a route does not take it for one floor when the stairs are beside it, unless the route must be step-free.
3. **Accessibility constraints.** The step-free option Phase 1 already has extends indoors: a step-free route uses elevators and ramps only, never stairs or escalators. An elevator that is out of service has to be closable without editing the file; that is an editor-facing switch, not a file change.
4. **Floor-aware navigation.** A route can start on one floor of one building and end on another floor of another, crossing outdoors between them. Each leg is drawn on its own floor plan, and the outdoor part on the campus map.
5. **Turn-by-turn text.** The existing `Directions` approach already turns bearing changes into turns and names the landmark passed. Indoors it adds a step per floor change ("Take the elevator to Level 3.") and uses rooms and desks as landmarks, since a compass heading means little inside a building.
6. **Pedestrian dead reckoning (PDR)**, to follow a person after they scan a QR anchor. It is the weakest part of the phase:
   - **Drift.** A phone counts steps well, and estimates each step's length less well [^pdr-steps]. The heading drifts with the gyroscope's bias, so the position error grows with the distance walked; the phone's placement, the way a person walks and magnetic interference inside buildings all add to it [^pdr-review]. No drift figure is quoted here: the two papers' full text could not be read when this was written (the publisher's site refused automated reading), so the size of the error is for slice 2.7 to measure.
   - **Permissions.** On iOS, Safari gives a page motion data only after the person grants it, through `DeviceMotionEvent.requestPermission()`, which must be called from a tap or click [^motion-permission]. A refusal is hard to undo: Safari offers no way to ask again after Cancel [^motion-cancel].
   - **Battery.** Reading the motion sensors continuously costs battery, and that cost would have to be measured on real phones before shipping.
   - **The alternative.** More QR anchors along a route let a person re-anchor ("Scan the code by the elevator") instead of trusting drift. That needs no sensor permission and no battery, and it fails visibly rather than quietly.
   - **Not measured here.** The ticket asks for a measurement on one real building if data allows. No building's indoor data exists yet, so nothing was measured; that is slice 2.7 below.

### Build slices

Each slice is one reviewed pull request. "Depends on" names what must have merged first.

| # | Slice | Depends on |
| --- | --- | --- |
| 2.1 | **Floors in the walkways file**: a `level` property on each line, connectors with a `kind` (`stairs`, `elevator`, `escalator`, `ramp`) and the levels they serve. The file is validated with errors that name the feature, and the node key includes the level. The outdoor file keeps working unchanged. | Phase 1 routing |
| 2.2 | **Routing across floors**: the graph follows connectors, an elevator carries a waiting cost, and a step-free route refuses stairs and escalators. Tests use a two-floor building with an elevator beside a stair. | 2.1 |
| 2.3 | **Indoor ends**: a route can start at a QR anchor or a point of interest on a floor, and end at another. A building is entered at the entrance nearest its indoor route, so outdoor and indoor routes join. | 2.2, #14, #15 |
| 2.4 | **Floor-aware directions**: a step per floor change, rooms and desks named as landmarks, and no compass heading indoors. | 2.3 |
| 2.5 | **The route on the floor plans**: each floor's leg drawn on its plan, with the switcher opening the floor where the route starts. | 2.3, #14 |
| 2.6 | **Authoring guide and checks**: how to draw a building's corridors and connectors in a GIS tool, and a command that checks a file before upload (disconnected corridors, a connector reaching a level that has no corridors). | 2.1 |
| 2.7 | **PDR spike**: a prototype behind a setting, measured in one building over set walks: drift per 100 m, the share of people who grant motion access, and battery use over 10 minutes. Its result decides whether PDR ships or QR re-anchoring stays the only method. | 2.3, one building's data from 2.6 |

### Data someone must author and keep

- **Each building's corridors, rooms reachable from them, and connectors, per floor**, drawn over the floor plans already uploaded for #14. The first draw of a large building is days of GIS work, not hours.
- **Changes as buildings change**: a renovation, a moved desk or a closed stair edits the file. Facilities or the wayfinding team would own the files; the add-on only reads them.
- **Elevator status**, if out-of-service elevators are to be avoided, kept by whoever already receives that status.

### Privacy

Phase 2 as scoped stores no position. A route is computed from two place ids and returned; the server keeps no record of who asked. PDR, if 2.7 ships it, runs in the browser and sends nothing back. The only state is the page's own while it is open.

### Effort

Slices 2.1 to 2.6 are each a pull request of the size Phase 1's routing slices were. Slice 2.7 is a time-boxed spike. The larger cost is the data: drawing and keeping each building's indoor network outlasts the code.

### Recommendation: go, building by building

**Go for slices 2.1 to 2.6, starting with one building whose indoor data someone has committed to draw and keep.** The phase reuses Phase 1's server-side routing and text directions. Its accessibility payoff, step-free routes that know where the elevators are, is the feature the outdoor routes cannot give. Its main risk is data, not technology, which a single-building start contains.

**Defer slice 2.7 (PDR) until 2.1 to 2.5 are in use.** QR re-anchoring answers "where am I" without permission prompts or drift, and the spike is worth running only if people ask for live following.

## Phase 3: positioning without asking the person

### What it would take, and where the platforms stop it

1. **Bluetooth beacons read in the browser (Web Bluetooth).**
   - **Safari on iOS has no Web Bluetooth at all**, in any version through 26.5, and WebKit records no plan to add it [^caniuse-bluetooth][^web-bluetooth-status].
   - **Chrome on Android cannot passively listen for beacons either.** Web Bluetooth's `requestDevice()` asks the person to pick one device to connect to, which is the wrong model for beacons. The scanning call, `requestLEScan()`, is disabled by default in every Chrome and Chrome for Android version caniuse lists [^caniuse-scan]. Its development was paused, behind an experimental flag [^scan-paused].
   - So no browser can position a person by beacons today.
2. **A progressive web app or a native shell.** A progressive web app runs in the same browser engine, so it inherits the limits above. A native app can range beacons:
   - **iOS**: through Core Location's beacon ranging (`CLBeaconIdentityConstraint`, iOS 13 and later) [^ios-beacons].
   - **Android**: through Bluetooth scanning. An app that uses scan results to find a location must declare `BLUETOOTH_SCAN` without `neverForLocation`, and must hold location permission. All of these are runtime permissions the person grants [^android-bt-permissions].
   - A native app is a separate product, with its own repository, store listings, release process and review by two app stores. It is not an add-on feature.
3. **Wi-Fi fingerprinting.**
   - **Not feasible in a browser**: no web API exposes nearby Wi-Fi networks or their signal strength. The W3C's fingerprinting guidance explains why browsers withhold signals like these [^w3c-fingerprinting]; this is the absence of an API, so the source given is the reason rather than a listing.
   - **Not feasible on iOS even natively**: iOS has no public API to scan nearby Wi-Fi networks [^ios-wifi].
   - **Possible but throttled on Android natively**: a foreground app may scan four times in two minutes, and all background apps together once in 30 minutes [^android-wifi]. That is too slow to follow a person walking.

### Data someone must author and keep

- **Beacons**: buying, placing, numbering and recording each one per floor, changing batteries on the schedule the chosen model needs, and surveying again after a move. That is a facilities program, not a content task.
- **Wi-Fi fingerprints**: a survey of signal strengths at points on every floor, repeated whenever access points change. Recorded here only to say it would not be pursued.

### Privacy

Phase 3 is where privacy decides the design:

- **A position is personal data inside a hospital campus**: where someone walked can reveal which clinic they visited. Any positioning must work on the phone alone and send no position to a server.
- **Consent**: the native permission prompts on both platforms are the floor, not the whole answer. The app would have to say in plain words what it reads and that nothing leaves the phone, before the system prompt.
- **Retention**: none. Nothing is stored after the app closes. Analytics, if any, count route requests and never positions.
- **Beacons do not track anyone by themselves.** They broadcast; the phone listens. The risk is in an app that would send what it hears, which the design above forbids.

### Effort

A native app with beacon ranging is a multi-month project with continuing costs (store accounts, OS updates, beacon maintenance), far beyond one pull request. It would start with a hardware survey and a spike, before any app is built.

### Recommendation: no-go for now

**No-go for Phase 3 while the campus has no native app.** Browsers cannot read beacons or Wi-Fi, so the add-on cannot deliver it. A native app would be a separate product decision, with its own budget and privacy review. QR anchors (#15) plus Phase 2's re-anchoring cover the same need without tracking anyone. Revisit if a native campus app is planned for other reasons, or if Web Bluetooth scanning ships in Chrome.

## Follow-up tickets

The go decision for Phase 2 is a person's to make: #54 records it. Each Phase 2 slice is filed blocked by #54 and by the slices and Phase 1 tickets it depends on. Phase 3 gets no tickets, because its recommendation is no-go.

| Slice | Ticket |
| --- | --- |
| 2.1 Floors and connectors in the walkways file | #55 |
| 2.2 Routing across floors | #56 |
| 2.3 Indoor ends | #57 |
| 2.4 Floor-aware directions | #58 |
| 2.5 The route on the floor plans | #59 |
| 2.6 Authoring guide and checks | #60 |
| 2.7 Dead-reckoning spike | #61 |

## Sources

[^pdr-steps]: "Step-Detection and Adaptive Step-Length Estimation for Pedestrian Dead-Reckoning at Various Walking Speeds Using a Smartphone", 2016. https://pmc.ncbi.nlm.nih.gov/articles/PMC5038701/
[^pdr-review]: A study of smartphone pedestrian dead reckoning and the sources of its error, among them heading drift from gyroscope bias. https://pmc.ncbi.nlm.nih.gov/articles/PMC6021937
[^motion-permission]: MDN, "DeviceMotionEvent: requestPermission() static method". https://developer.mozilla.org/en-US/docs/Web/API/DeviceMotionEvent/requestPermission_static
[^motion-cancel]: Apple Support Communities, "Safari - Unable to re-request the DeviceMotionEvent after pressing Cancel". https://discussions.apple.com/thread/255598032
[^caniuse-bluetooth]: Can I use, "Web Bluetooth". https://caniuse.com/web-bluetooth
[^web-bluetooth-status]: Web Bluetooth Community Group, implementation status, and WebKit bug 101034. https://raw.githubusercontent.com/whatwg/bluetooth/main/implementation-status.md and https://bugs.webkit.org/show_bug.cgi?id=101034
[^caniuse-scan]: Can I use, "Bluetooth API: requestLEScan". https://caniuse.com/mdn-api_bluetooth_requestlescan
[^scan-paused]: Web Bluetooth Community Group mailing list, June 2020: `requestLEScan()` is a prototype behind flags, and its development is paused. https://lists.w3.org/Archives/Public/public-web-bluetooth-log/2020Jun/0018.html
[^ios-beacons]: Apple Developer Documentation, "CLBeaconIdentityConstraint". https://developer.apple.com/documentation/corelocation/clbeaconidentityconstraint
[^android-bt-permissions]: Android Developers, "Bluetooth permissions". https://developer.android.com/develop/connectivity/bluetooth/bt-permissions
[^w3c-fingerprinting]: W3C, "Mitigating Browser Fingerprinting in Web Specifications", 2025. https://www.w3.org/TR/fingerprinting-guidance/
[^ios-wifi]: Apple Developer Documentation, "TN3111: iOS Wi-Fi API overview", and the Apple Developer Forums answer that iOS has no general-purpose Wi-Fi scanning API. https://developer.apple.com/documentation/technotes/tn3111-ios-wifi-api-overview and https://developer.apple.com/forums/thread/788783
[^android-wifi]: Android Developers, "Wi-Fi scanning overview": throttling limits from Android 9. https://developer.android.com/develop/connectivity/wifi/wifi-scan
