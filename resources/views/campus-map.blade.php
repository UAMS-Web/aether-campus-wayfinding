{{--
    The campus map block (UAMSWeb\Aether\CampusWayfinding\Tags\CampusMap).

    The list of places is the content and is always rendered; the map is drawn over
    it by resources/js/campus-map.js only when a map style is configured. The map's
    controls and canvas start hidden, so a page without JavaScript shows the list
    alone and no control that cannot work.
--}}
<section class="campus-map" id="{{ $id }}" aria-labelledby="{{ $id }}-heading" data-campus-map
    @if ($styleUrl !== null)
        data-style-url="{{ $styleUrl }}"
        data-default-view="{{ $defaultView }}"
        @if ($center !== null) data-center-lat="{{ $center['lat'] }}" data-center-lng="{{ $center['lng'] }}" @endif
    @endif
>
    <h2 id="{{ $id }}-heading" class="campus-map__heading">{{ $heading }}</h2>

    @if ($styleUrl !== null)
        <div class="campus-map__controls" data-campus-map-controls hidden>
            <button type="button" class="campus-map__toggle" aria-controls="{{ $id }}-canvas" aria-expanded="false" data-campus-map-toggle>Show map</button>
            <button type="button" class="campus-map__locate" data-campus-map-locate>Show my location</button>
        </div>
        <div id="{{ $id }}-canvas" class="campus-map__canvas" role="region" aria-label="Map: {{ $heading }}" data-campus-map-canvas hidden></div>
        <p class="campus-map__status" role="status" data-campus-map-status></p>
    @endif

    @if ($places === [])
        <p class="campus-map__empty">No places to show.</p>
    @else
        <ol class="campus-map__list" aria-label="Places: {{ $heading }}" data-campus-map-list>
            @foreach ($places as $place)
                <li class="campus-map__place" id="{{ $id }}-place-{{ $loop->iteration }}" tabindex="-1"
                    data-campus-map-place
                    data-place-id="{{ $place->id }}"
                    data-title="{{ $place->title }}"
                    @if ($place->category !== null) data-category="{{ $place->category }}" @endif
                    @if ($place->hasCoordinate()) data-lat="{{ $place->lat }}" data-lng="{{ $place->lng }}" @endif
                >
                    <h3 class="campus-map__place-title">{{ $place->title }}</h3>
                    @if ($place->category !== null)
                        <p class="campus-map__place-category">Category: {{ $place->category }}</p>
                    @endif
                    @if ($place->floor !== null)
                        <p class="campus-map__place-floor">Floor: {{ $place->floor }}</p>
                    @endif
                    @if ($place->description !== null)
                        <p class="campus-map__place-description">{{ $place->description }}</p>
                    @endif
                    @if ($styleUrl !== null && $place->hasCoordinate())
                        <button type="button" class="campus-map__show" data-campus-map-show hidden>Show {{ $place->title }} on the map</button>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif

    @if ($styleUrl !== null)
        <link rel="stylesheet" href="{{ $stylesheet }}">
        <script type="module" src="{{ $script }}"></script>
    @endif
</section>
