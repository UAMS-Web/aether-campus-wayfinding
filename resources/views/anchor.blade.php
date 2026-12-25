{{--
    Where a QR code start point says the person is, rendered by `{{ campus_anchor }}`
    (UAMSWeb\Aether\CampusWayfinding\Tags\CampusAnchor). A code not in use gets a
    plain notice and the way to the directory, never an error page.
--}}
<section class="campus-anchor" data-campus-anchor>
    <link rel="stylesheet" href="{{ $stylesheet }}">
    @if ($anchor !== null)
        <h1>You are at {{ $anchor->place->title }}</h1>
        @if ($anchor->place->floor !== null)
            <p class="campus-anchor__floor">Floor: {{ $anchor->place->floor }}</p>
        @endif
        <p>The walking route below starts here. Choose where you are going.</p>
        <ul class="campus-anchor__links">
            @if ($anchor->floorUrl !== null)
                <li><a href="{{ $anchor->floorUrl }}">See the floor plan</a></li>
            @endif
            @if ($placeUrl !== null)
                <li><a href="{{ $placeUrl }}">{{ $anchor->place->title }} in the campus directory</a></li>
            @endif
        </ul>
    @else
        <h1>This code is not in use</h1>
        <p>The code may have been taken down or typed in wrong.</p>
        @if ($directoryUrl !== null)
            <p><a href="{{ $directoryUrl }}">Find a place in the campus directory</a></p>
        @endif
    @endif
</section>
