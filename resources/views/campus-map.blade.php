{{--
    The campus map block (UAMSWeb\Aether\CampusWayfinding\Tags\CampusMap).

    The list of places is the content and is always rendered; the map is drawn over
    it by resources/js/campus-map.js only when a map style is configured. The map's
    controls and canvas start hidden, so a page without JavaScript shows the list
    alone and no control that cannot work. When the site has walkways, the route
    form and its result come first, before the map in reading order, and start
    hidden for the same reason; the result is text, so it needs no map. A start
    the page chose, as a QR code page does, is said in the form, so it shows only
    where a route can be asked for.
--}}
<section class="campus-map" id="{{ $id }}" aria-labelledby="{{ $id }}-heading" data-campus-map
    @if ($styleUrl !== null)
        data-style-url="{{ $styleUrl }}"
        data-default-view="{{ $defaultView }}"
        @if ($center !== null) data-center-lat="{{ $center['lat'] }}" data-center-lng="{{ $center['lng'] }}" @endif
    @endif
>
    <h2 id="{{ $id }}-heading" class="campus-map__heading">{{ $heading }}</h2>

    @if ($routeUrl !== null)
        <form class="campus-map__route" action="{{ $routeUrl }}" method="get" aria-labelledby="{{ $id }}-route-heading" data-campus-map-route
            @if ($directoryUrl !== null) data-directory-url="{{ $directoryUrl }}" @endif
            hidden novalidate>
            <h3 id="{{ $id }}-route-heading" class="campus-map__route-heading">Walking route</h3>
            @php($start = $from === null ? null : collect($routePlaces)->firstWhere('id', $from))
            @if ($start !== null)
                <p class="campus-map__route-start">The start is set to {{ $start->title }}. Choose where you are going.</p>
            @endif
            @foreach (['from' => 'From', 'to' => 'To'] as $field => $label)
                <p class="campus-map__route-field">
                    <label for="{{ $id }}-route-{{ $field }}">{{ $label }}</label>
                    <select id="{{ $id }}-route-{{ $field }}" name="{{ $field }}" data-campus-map-route-{{ $field }}>
                        <option value="">Choose a place</option>
                        @foreach ($routePlaces as $place)
                            <option value="{{ $place->id }}"@if ($field === 'from' && $place->id === $from) selected @endif @if ($place->hasCoordinate()) data-lat="{{ $place->lat }}" data-lng="{{ $place->lng }}" @endif>{{ $place->title }}</option>
                        @endforeach
                    </select>
                </p>
            @endforeach
            <p class="campus-map__route-field">
                <input type="checkbox" id="{{ $id }}-route-step-free" name="step_free" value="1" data-campus-map-route-step-free>
                <label for="{{ $id }}-route-step-free">Step-free route (no steps, step-free entrances where recorded)</label>
            </p>
            <p class="campus-map__route-actions">
                <button type="submit" class="campus-map__route-go">Show route</button>
                <button type="button" class="campus-map__route-here" data-campus-map-route-here>Start from the place nearest me</button>
            </p>
            <p class="campus-map__route-status" role="status" data-campus-map-route-status></p>
        </form>
        <section class="campus-map__route-result" aria-labelledby="{{ $id }}-route-summary" data-campus-map-route-result hidden>
            <h3 id="{{ $id }}-route-summary" class="campus-map__route-summary" data-campus-map-route-summary></h3>
            <ul class="campus-map__route-notes" data-campus-map-route-notes hidden></ul>
            <ol class="campus-map__route-steps" aria-label="Steps" data-campus-map-route-steps></ol>
            <p class="campus-map__route-floors" data-campus-map-route-floors hidden><a href="">See this route on the floor plans</a></p>
            <p class="campus-map__route-tools" data-campus-map-route-tools hidden>
                <button type="button" data-campus-map-route-print>Print the route</button>
                <button type="button" data-campus-map-route-copy>Copy the steps</button>
            </p>
            <p class="campus-map__route-error" data-campus-map-route-error hidden></p>
        </section>
    @endif

    @if ($styleUrl !== null)
        <div class="campus-map__controls" data-campus-map-controls hidden>
            <button type="button" class="campus-map__toggle" aria-controls="{{ $id }}-canvas" aria-expanded="false" data-campus-map-toggle>Show map</button>
            <button type="button" class="campus-map__locate" data-campus-map-locate>Show my location</button>
        </div>
        <div id="{{ $id }}-canvas" class="campus-map__canvas" data-campus-map-canvas hidden></div>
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

    @if ($script !== null)
        <link rel="stylesheet" href="{{ $stylesheet }}">
        <script type="module" src="{{ $script }}"></script>
    @endif
</section>
