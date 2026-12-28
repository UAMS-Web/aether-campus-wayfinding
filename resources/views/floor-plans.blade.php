{{--
    A building's floor plans (UAMSWeb\Aether\CampusWayfinding\Tags\CampusFloorPlans).

    Each floor is its text description and its list of places, with the plan
    drawn as an inline SVG when the floor has one. When each floor has its own
    page, only the floor asked for is shown and the switcher's links open the
    others; resources/js/floor-plans.js makes them switch in place and announce
    the change. When the pages are turned off, every floor is shown and the
    links go to each floor's section.
--}}
@php
    $h = 'h'.$level;
    $sub = 'h'.($level + 1);
    $current = $building->currentFloor();
@endphp
<section class="floor-plans" id="{{ $id }}" aria-labelledby="{{ $id }}-heading" data-floor-plans data-building="{{ $building->title }}">
    <{{ $h }} id="{{ $id }}-heading" class="floor-plans__heading">{{ $building->title }} floor plans</{{ $h }}>

    @if ($route !== null)
        <section class="floor-plans__route" aria-labelledby="{{ $id }}-route-heading" data-floor-plans-route>
            <{{ $sub }} id="{{ $id }}-route-heading" class="floor-plans__floor-heading">Your route from {{ $route->from->title }} to {{ $route->to->title }}</{{ $sub }}>
            <p>{{ $route->summary() }}</p>
            @foreach ($route->notes as $note)
                <p>{{ $note }}</p>
            @endforeach
            <ol class="floor-plans__route-steps">
                @foreach ($route->steps as $step)
                    <li>{{ $step['instruction'] }}</li>
                @endforeach
            </ol>
            @if ($onward !== null)
                <p><a href="{{ $onward }}">See the floor plans of {{ $route->to->title }}'s building</a></p>
            @endif
        </section>
    @elseif ($routeFailure !== null)
        <p class="floor-plans__notice" data-floor-plans-route-failure>{{ $routeFailure }}</p>
    @endif

    @if ($current === null)
        <p class="floor-plans__none" data-floor-plans-none>Floor plans are not available for this building.@if ($building->elsewhere !== []) Its places are listed below.@endif</p>
    @else
        @if ($building->fellBack)
            <p class="floor-plans__notice" data-floor-plans-fallback>That floor was not found, so the first floor is shown.</p>
        @endif

        <nav class="floor-plans__switcher" aria-label="Floors of {{ $building->title }}">
            <ul class="floor-plans__floors">
                @foreach ($building->floors as $index => $plan)
                    <li>
                        <a href="{{ $links[$plan->slug] }}" class="floor-plans__floor-link" data-floor-plans-link data-floor="{{ $plan->slug }}"
                            @if ($index === $building->current) aria-current="page" @endif>{{ $plan->label }}</a>
                    </li>
                @endforeach
            </ul>
        </nav>
        <p class="floor-plans__status" role="status" data-floor-plans-status></p>

        @foreach ($building->floors as $index => $plan)
            @php $markers = $plan->markers(); @endphp
            <section class="floor-plans__floor" id="{{ $id }}-floor-{{ $plan->slug }}" aria-labelledby="{{ $id }}-floor-{{ $plan->slug }}-heading"
                data-floor-plans-floor data-floor="{{ $plan->slug }}"
                @if ($separatePages && $index !== $building->current) hidden @endif>
                <{{ $sub }} id="{{ $id }}-floor-{{ $plan->slug }}-heading" class="floor-plans__floor-heading">{{ $plan->label }}</{{ $sub }}>
                <div class="floor-plans__description">{!! nl2br(e($plan->description)) !!}</div>

                @if ($lines[$plan->slug] !== [])
                    <p class="floor-plans__route-here">Your route crosses this floor; it is drawn on the plan.</p>
                @endif

                @if ($plan->drawing !== null)
                    <figure class="floor-plans__plan">
                        <svg class="floor-plans__drawing" viewBox="{{ $plan->drawing->viewBox() }}" role="img" aria-label="Plan of {{ $plan->label }}, {{ $building->title }}. The text above describes it, and the list below names the numbered places.">
                            @foreach ($plan->drawing->shapes as $shape)
                                <path class="floor-plans__{{ $shape['kind'] }}" d="{{ $shape['d'] }}">@if ($shape['name'] !== null)<title>{{ $shape['name'] }}</title>@endif</path>
                            @endforeach
                            @foreach ($lines[$plan->slug] as $points)
                                <polyline class="floor-plans__route-line" points="{{ $points }}"></polyline>
                            @endforeach
                            @foreach ($markers as $marker)
                                <g class="floor-plans__marker" transform="translate({{ round($marker['x'], 1) }} {{ round($marker['y'], 1) }})">
                                    <circle r="14"></circle>
                                    <text text-anchor="middle" dominant-baseline="central">{{ $marker['number'] }}</text>
                                </g>
                            @endforeach
                        </svg>
                    </figure>
                @elseif ($plan->planFailed)
                    <p class="floor-plans__notice" data-floor-plans-unavailable>The plan of this floor cannot be shown. The description above and the places below cover it.</p>
                @endif

                @if ($plan->places === [])
                    <p class="floor-plans__empty">No places are listed on this floor.</p>
                @else
                    <ol class="floor-plans__places" aria-label="Places on {{ $plan->label }}" data-floor-plans-places>
                        @foreach ($plan->places as $place)
                            @include('aether-campus-wayfinding::floor-plans-place', ['place' => $place, 'marker' => $markers[$place->id] ?? null, 'level' => $level + 2])
                        @endforeach
                    </ol>
                @endif
            </section>
        @endforeach
    @endif

    @if ($building->elsewhere !== [])
        <section class="floor-plans__elsewhere" aria-labelledby="{{ $id }}-elsewhere-heading">
            @if ($current !== null)
                <{{ $sub }} id="{{ $id }}-elsewhere-heading" class="floor-plans__floor-heading">Other places in {{ $building->title }}</{{ $sub }}>
                <p>These places give no floor, or a floor without a plan.</p>
            @else
                <{{ $sub }} id="{{ $id }}-elsewhere-heading" class="floor-plans__floor-heading">Places in {{ $building->title }}</{{ $sub }}>
            @endif
            <ol class="floor-plans__places" aria-label="Places in {{ $building->title }}" data-floor-plans-elsewhere>
                @foreach ($building->elsewhere as $place)
                    @include('aether-campus-wayfinding::floor-plans-place', ['place' => $place, 'marker' => null, 'level' => $level + 2])
                @endforeach
            </ol>
        </section>
    @elseif ($current === null)
        <p class="floor-plans__empty">No places are listed in this building.</p>
    @endif

    <link rel="stylesheet" href="{{ $stylesheet }}">
    @if ($current !== null && $separatePages)
        <script type="module" src="{{ $script }}"></script>
    @endif
</section>
