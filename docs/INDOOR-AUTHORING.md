# Drawing a building's indoor network

<!-- cspell:words QGIS EPSG jqlang -->

This guide is for whoever draws and keeps a building's walkways indoors: its corridors, the rooms reached from them, and the stairs, elevators, escalators and ramps between floors. The drawing goes in the same walkways file as the outdoor paths, the GeoJSON file `routing.paths` names. The README's [route endpoint](../README.md#route-endpoint) section defines the file; this guide says how to draw one that routes well, and how to check it before uploading it.

The steps use [QGIS](https://qgis.org/), which is free and runs on Windows, macOS and Linux. Any GIS tool that edits GeoJSON lines and points, snaps to vertices and exports GeoJSON in longitude and latitude can do the same.

## What the file holds indoors

| Feature | Geometry | Properties |
| --- | --- | --- |
| Corridor | `LineString` or `MultiLineString` | `level` (required indoors), `name`, `steps`, `surface`, `slope`, `closed` |
| Connector | `Point` | `kind` (`stairs`, `elevator`, `escalator` or `ramp`), `levels`, `name`, `closed` |

- **A level is a whole number**, the same on every corridor of that floor: `1`, `2`, and `-1` for a basement. It does not have to match the floor's label on signs, but keep one numbering for the whole campus, so a connector's levels mean the same floors in every building.
- **Two lines join only where they share a point and a level.** A corridor on level 2 drawn over one on level 1 never joins it, even where their points coincide. A line with no `level` is outdoors and joins only outdoor lines.
- **A connector joins its levels at its point.** It has to sit exactly on a point of a corridor on each level it serves, or it joins nothing there.

## Before drawing

1. Create a project whose coordinate reference system is **WGS 84 (EPSG:4326)**, so coordinates are longitude and latitude as GeoJSON stores them.
2. Add the building's floor plans as a background for each floor: the same `.geojson` plans uploaded to its Floor Plan entries, or the architect's drawings, georeferenced over a base map.
3. Open the walkways file as a layer, or create a new GeoJSON line layer with the fields `level` (integer), `name` (text), `steps` (boolean) and `closed` (boolean). Create a GeoJSON point layer for connectors with `kind` (text), `levels` (a list of integers, or text, see below), `name` (text) and `closed` (boolean).
4. Turn on snapping (**Project > Snapping Options**): snap to **vertex**, with a tolerance of about 10 pixels, on both layers. Turn on **topological editing**, so moving a shared point moves it in every line that has it.

## Drawing corridors

- **Draw along the middle of each corridor**, one line per straight run or per named corridor, on its floor's level.
- **End every line on a point of the line it meets.** Where two corridors cross or a corridor branches, both lines need a point at the junction; a line that crosses another between points does not join it. Snapping places the shared point; a line that ends a few centimeters short looks joined and is not.
- **Add a point wherever a route may turn or stop**: at each junction, each door off the corridor, and each change of floor surface or slope.
- **Mark what a step-free route must avoid**: `steps: true` on a stretch with even one step, and `surface` and `slope` in words where they matter ("carpet", "steep"). A stretch with steps is its own line.
- **Close rather than delete**: set `closed: true` on a corridor shut for a while, and clear it when it opens. Its drawing stays in the file and is checked as if it were open, so it is right when it opens again. The same goes for the check's joins: a corridor whose only link to the rest runs through a closed one is not reported, although no route reaches it while the other stays closed.

## Rooms

The file has no room features. A room is reached by its door:

- **Draw a short line from the corridor through the door** into the room, ending at a point inside it, on the room's level. That end is where a route to the room arrives.
- **Routes do not reach rooms yet.** Today a place joins only outdoor walkways; joining a place to the corridors of its floor is slice 2.3 of [`INDOOR-ROUTING.md`](INDOOR-ROUTING.md). Drawing the door lines now makes the file ready for it.
- **A place joins the walkways at a point, never partway along a line**, within `routing.snap_distance` meters (75 by default) of the place's own point. Give the room's point of interest a map point near the end of its door line, so that once places join indoor points it joins there and not at a corridor point beyond a wall.
- **A large room with several doors** gets a line through each door to the same inside point.

## Connectors

- **Draw one point per stair, elevator, escalator or ramp between floors**, exactly on a corridor point on every level it serves. Snapping to the corridor's vertex on one level puts the point at the same place on every level, so draw the corridors of each floor with a point at the connector's place.
- **`kind`** is one of `stairs`, `elevator`, `escalator` or `ramp`. Stairs and escalators count as steps, so a step-free route never takes them.
- **`levels`** lists every level the connector stops at: an elevator serving floors 1 to 4 is `[1, 2, 3, 4]`. A route counts an elevator's wait, so it takes stairs beside an elevator for up to three levels. If the field is a text field, check after export that `levels` is a JSON list of numbers, such as `"levels": [1, 2]`, not the text `"[1, 2]"`; the check reports the text form as an invalid connector.
- **`name`** is what a sign calls it ("Elevator A", "North stair"); routes will use it in their steps.
- **An elevator out of service** is closed with `closed: true` until it is back.

## Exporting

Export each layer, or the combined layer, with **Export > Save Features As**: format **GeoJSON**, CRS **EPSG:4326**, and the layer option **RFC7946** set to `YES`. Keep **COORDINATE_PRECISION** at 7 or more decimals: routing joins points that agree to 7 decimals (about a centimeter), so rounding to fewer can join points that should stay apart, and a tool that writes more keeps shared points equal.

Corridors, connectors and the outdoor paths go into one `FeatureCollection`. A QGIS layer holds one geometry type, so the lines and the connector points are exported as separate files; combine their `features` lists into one file, for example with [jq](https://jqlang.org/):

```bash
jq -s '{type: "FeatureCollection", features: (map(.features) | add)}' lines.geojson connectors.geojson > walkways.geojson
```

## Checking before upload

Run the check on the file before it replaces the one routing reads:

```bash
php artisan aether-campus-wayfinding:check-walkways path/to/walkways.geojson
```

Without a path it checks the file `routing.paths` names. It prints each problem with the feature's index in the file and its `name`, and exits with `1` when there is a problem and `0` when there is none, so a deploy script can stop on it:

| Problem | What to fix |
| --- | --- |
| The file cannot be read, or a feature is not a valid walkway or connector | The message names the feature and the property; fix it and check again. It is reported alone, because routing cannot read the file at all. |
| A corridor shares no point with another corridor or connector on its level | Snap one of its ends onto a point of the corridor it meets. No route reaches it as drawn. |
| A corridor ends within 1 m of another feature's point without sharing it | Move the end onto that point. Each side of the gap is reported. |
| A connector serves a level that has no corridors | Draw that floor's corridors, or take the level out of `levels`. |
| A connector is not on a point of any corridor on a level it serves | Move it onto the corridor point the message names as nearest, or add a point to that floor's corridor where the connector is. |

A corridor that is the only feature on its level is not reported, since it is that floor's whole network. The check does not test that a floor reaches the outdoor paths: routes do not go inside yet, and joining a building's entrances to its corridors is the next slice's work ([`INDOOR-ROUTING.md`](INDOOR-ROUTING.md), slice 2.3).

## Keeping it current

The file changes as the building does: a renovation, a moved desk, a closed stair. Edit the drawing, run the check, and upload the file in place of the old one. Routing reads the new file at the next request after its modification time or size changes.
