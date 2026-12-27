"""Break the code one change at a time, and check that the repaired test for it fails.

Usage: python break.py check            every change matches the code once
       python break.py run php|js|web   apply each, run its test, restore; exits 1 when one survives
Run from the repository root. Never run it in a tree with uncommitted work.
"""
import subprocess, sys

CHANGES = [
    ('php', 'resources/collection-blueprints/campus_anchors/anchor.yaml', '              duplicate: false\n', '', 'tests/Integration/DuplicatedEntriesTest.php', 'gives a duplicated start point a code of its own'),
    ('php', 'resources/collection-blueprints/campus_beacons/beacon.yaml', '              duplicate: false\n', '', 'tests/Integration/DuplicatedEntriesTest.php', 'gives a duplicated beacon no identifier'),
    ('php', 'src/ServiceProvider.php', '        FloorPlanContainer::allowUploads();\n', '', 'tests/Integration/FloorPlanContainerTest.php', 'lets the Control Panel upload a .geojson file'),
    ('php', 'src/FloorPlans/FloorPlanContainer.php', '[...$allowed, self::EXTENSION]', '[self::EXTENSION]', 'tests/Integration/FloorPlanContainerTest.php', 'keeps the upload extensions the host lists'),
    ('php', 'src/FloorPlans/FloorPlanContainer.php', 'if (! in_array(self::EXTENSION, $allowed, true)) {', 'if (true) {', 'tests/Integration/FloorPlanContainerTest.php', 'keeps the upload extensions the host lists'),
    ('php', 'src/Actions/DownloadAnchorQrCode.php', "            'min' => QrCode::MIN_SIZE,\n", '', 'tests/Integration/DownloadAnchorQrCodeTest.php', 'refuses a width outside the limits'),
    ('php', 'src/Actions/DownloadAnchorQrCode.php', "            'max' => QrCode::MAX_SIZE,\n", '', 'tests/Integration/DownloadAnchorQrCodeTest.php', 'refuses a width outside the limits'),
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
