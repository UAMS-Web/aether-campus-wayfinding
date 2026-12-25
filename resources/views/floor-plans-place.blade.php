{{--
    One place in a floor plan's list (resources/views/floor-plans.blade.php): its
    marker number when the plan shows it, its name, category and description.
--}}
<li class="floor-plans__place" data-floor-plans-place data-place-id="{{ $place->id }}" data-title="{{ $place->title }}">
    <h{{ $level }} class="floor-plans__place-title">
        @if ($marker !== null)<span class="floor-plans__place-number">{{ $marker['number'] }}<span class="floor-plans__visually-hidden"> on the plan:</span></span>@endif
        {{ $place->title }}
    </h{{ $level }}>
    @if ($place->category !== null)
        <p class="floor-plans__place-category">Category: {{ $place->category }}</p>
    @endif
    @if ($place->description !== null)
        <p class="floor-plans__place-description">{{ $place->description }}</p>
    @endif
</li>
