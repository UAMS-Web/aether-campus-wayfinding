"""Break the code one change at a time, and check that the repaired test for it fails.

Usage: python break.py check            every change matches the code once
       python break.py run php|js|web   apply each, run its test, restore; exits 1 when one survives
Run from the repository root. Never run it in a tree with uncommitted work.
"""
import subprocess, sys

DIR = 'src/Routing/Directions.php'
IND = 'tests/Integration/IndoorRouteTest.php'
DT = 'tests/Unit/Routing/DirectionsTest.php'
JT = 'resources/js/campus-map/route.test.mjs'
JS = 'resources/js/campus-map/route.js'
# kind, file, before, after, test file, test name (part of it)
CHANGES = [
    ('php', DIR, "if (abs(self::change($before, $heading)) >= self::TURN && $leg['branches'] !== []) {", 'if (false) {', DT, 'starts a new step where a junction'),
    ('php', DIR, "(! isset($nearest[$best['index']]) || $best['distance'] < $nearest[$best['index']]['distance'])", "! isset($nearest[$best['index']])", DT, 'names the nearest place of interest'),
    ('php', 'src/Routing/Geo.php', 'atan2(sin($dLng) * cos($phi2), ', 'atan2(sin($dLng), ', DT, 'measures a diagonal bearing'),
    ('php', DIR, "'south', 'south-west', 'west'", "'south', 'south-east', 'west'", DT, 'names a bearing by the nearest'),
    ('php', 'src/Routing/PathGraphReader.php', "is_array($geometry['coordinates'] ?? null) ? $geometry['coordinates'] : [null]", "is_array($geometry['coordinates'] ?? null) ? [array_merge(...$geometry['coordinates'])] : [null]", 'tests/Unit/Routing/PathGraphReaderTest.php', 'reads each line of a MultiLineString'),
    ('php', 'src/Directory/DirectorySearch.php', 'uasort($categories, strnatcasecmp(...));', 'ksort($categories);', 'tests/Unit/Directory/DirectorySearchTest.php', 'offers each category once'),
    ('php', 'src/Routing/WalkwaysCheck.php', "$record['lat'], $record['lng']);\n                if ($nearest === null || $meters < $nearest['meters']) {", "$record['lat'], $record['lng']);\n                if (true) {", 'tests/Unit/Routing/WalkwaysCheckTest.php', 'names the nearest of several records'),
    ('php', 'tests/Integration/AnchorsEndpointTest.php', 'uses(PreventsSavingStacheItemsToDisk::class);', "Statamic\\Facades\\Entry::make();", 'tests/Unit/SeededTestsStayInMemoryTest.php', 'keeps every class that seeds'),
    ('php', 'src/Routing/RoutePlanner.php', '($destination->level !== null ? $destination : null)', '$destination', IND, 'gives no floor plans address'),
    ('php', 'src/Tags/CampusFloorPlans.php', 'if ($route instanceof Route && $floor === null) {', 'if ($route instanceof Route) {', IND, 'opens on the floor a route starts from'),
    ('php', DIR, 'return $indoors ? "{$turn}{$onto} for {$meters} m." : "', 'return "', IND, 'gives turns and no compass heading'),
    ('php', DIR, '''($indoors ? '' : ", heading {$compass},")''', '", heading {$compass},"', IND, 'gives turns and no compass heading'),
    ('php', 'src/FloorPlans/RouteOnFloors.php', ': in_array($floor->order, $levels, true)', ': false', IND, 'opens a building without drawings'),
    ('php', 'src/FloorPlans/RouteOnFloors.php', "':page:'.request()->ip()", "':page:'", IND, 'limits the routes one address'),
    ('php', DIR, 'default => "Take the {$stretch[\'kind\']}"', 'default => "Use the {$stretch[\'kind\']}"', IND, 'leaves a building from a room'),
    ('php', 'src/Routing/RoutePlanner.php', "?? [])\n            : null;", "?? [])\n            : ($stepFree && $place->kind === PlaceDirectory::SUPPLIED ? self::noStepFreeEntrance($place->title, $role, []) : null);", 'tests/Integration/PlaceSourcesTest.php', 'routes to and from a supplied place'),
    ('php', 'routes/web.php', "$prefix = AnchorPage::prefix();\n    if ($prefix !== null) {", "$prefix = AnchorPage::prefix();\n    if (true) {", 'tests/Integration/AnchorPagesTest.php', 'serves no pages when the host turns them off'),
    ('php', 'src/Actions/DownloadAnchorQrCode.php', '            && $item->collectionHandle() === AnchorDirectory::COLLECTION\n', '', 'tests/Integration/DownloadAnchorQrCodeTest.php', 'is offered on one anchor'),
    ('php', 'resources/views/page_builder/_uamsweb_block_campus_map.antlers.html', ' :start_building="start_building"', '', 'tests/Integration/CampusMapBlockTest.php', 'renders through the page builder view'),
    ('php', 'resources/views/page_builder/_uamsweb_block_campus_map.antlers.html', ' :default_view="default_view"', '', 'tests/Integration/CampusMapBlockTest.php', 'renders through the page builder view'),
    ('php', 'src/Beacons/BeaconTable.php', "usort($rows, static fn (array $a, array $b): int => [$a['beacon'], $a['place']] <=> [$b['beacon'], $b['place']]);", '', 'tests/Integration/BeaconsEndpointTest.php', 'returns every beacon in use'),
    ('js', JS, 'if (best === null || meters < best.meters) {', 'if (true) {', JT, 'chooses the nearest place'),
    ('js', JS, "        typeof route.summary === 'string' &&\n", '', JT, 'cannot be reached for anything'),
    ('js', JS, "        route.steps.every((step) => typeof step?.instruction === 'string') &&\n", '', JT, 'cannot be reached for anything'),
    ('js', JS, ' && Number.isFinite(point[0])', '', JT, 'cannot be reached for anything'),
    # These need `npm run build` after the change, since the pages load the built files
    ('web', 'resources/js/campus-map.css', '        color: #000 !important;\n', '', 'tests/Browser/campus-route.spec.js', 'prints the steps in black'),
    ('web', 'resources/js/campus-map.js', 'for (const place of places) {\n            if (place.lat === null', 'for (const place of [...places].reverse()) {\n            if (place.lat === null', 'tests/Browser/campus-map.spec.js', 'reaches every control in order'),
]

read = lambda p: open(p, encoding='utf-8', newline='').read().replace('\r\n', '\n')

if sys.argv[1] == 'check':
    bad = 0
    for kind, path, before, after, test, name in CHANGES:
        n, t = read(path).count(before), read(test).count(name)
        ok = n == 1 and t == 1
        bad += not ok
        print('ok ' if ok else 'BAD', n, t, path, '|', name)
    print(len(CHANGES), 'changes,', bad, 'bad')
    sys.exit(bool(bad))

survived = 0
for kind, path, before, after, test, name in CHANGES:
    if kind != sys.argv[2]:
        continue
    whole = read(path)
    assert whole.count(before) == 1, path
    command = {'php': ['vendor/bin/pest', test, '--filter', name], 'js': ['npx', 'vitest', 'run', test, '-t', name], 'web': ['npx', 'playwright', 'test', test, '-g', name]}[kind]
    codes = []
    for text in (whole, whole.replace(before, after)):
        open(path, 'w', encoding='utf-8', newline='').write(text)
        if kind == 'web':
            subprocess.run(['npm', 'run', 'build'], check=True, capture_output=True)
            subprocess.run(['vendor/bin/pest', '--testsuite=Browser'], check=True, capture_output=True)
        done = subprocess.run(command, capture_output=True, text=True, encoding='utf-8')
        codes.append(done.returncode)
    open(path, 'w', encoding='utf-8', newline='').write(whole)
    killed = codes[0] == 0 and codes[1] != 0
    survived += not killed
    print('KILLED  ' if killed else 'SURVIVED', codes, path, '|', name, flush=True)
    print('\n'.join((done.stdout + done.stderr).strip().splitlines()[-25:]), flush=True)
sys.exit(bool(survived))
