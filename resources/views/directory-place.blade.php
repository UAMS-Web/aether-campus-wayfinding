{{--
    One place in the directory, rendered by `{{ campus_directory:place }}`:
    what it is, where it is and how to reach it without steps.
--}}
<article class="campus-directory-place" data-campus-directory-place-page>
    <link rel="stylesheet" href="{{ $stylesheet }}">
    <h{{ $level }}>{{ $place->title }}</h{{ $level }}>

    @if ($place->description !== null)
        <p>{{ $place->description }}</p>
    @endif

    <dl class="campus-directory-place__facts">
        @if ($place->category !== null)
            <dt>Category</dt>
            <dd>{{ $place->category }}</dd>
        @endif
        @if ($building !== null)
            <dt>Building</dt>
            <dd>
                @if ($building['url'] !== null)
                    <a href="{{ $building['url'] }}">{{ $building['title'] }}</a>
                @else
                    {{ $building['title'] }}
                @endif
            </dd>
        @endif
        @if ($place->floor !== null)
            <dt>Floor</dt>
            <dd>{{ $place->floor }}</dd>
        @endif
        @if ($place->address !== null)
            <dt>Address</dt>
            <dd>{{ $place->address }}</dd>
        @endif
        @if ($place->parking !== null)
            <dt>Parking</dt>
            <dd>{{ $place->parking }}</dd>
        @endif
        @if ($place->url !== null)
            <dt>Web page</dt>
            <dd><a href="{{ $place->url }}">{{ $place->title }}</a></dd>
        @endif
        @if (! $place->hasCoordinate())
            <dt>Location</dt>
            <dd>Not yet on the campus map.</dd>
        @endif
    </dl>

    @if ($accessibility !== null)
        <h{{ min(6, $level + 1) }}>Accessibility</h{{ min(6, $level + 1) }}>
        <p>{!! nl2br(e($accessibility)) !!}</p>
    @endif

    @if ($entrances !== [])
        <h{{ min(6, $level + 1) }}>Step-free entrances</h{{ min(6, $level + 1) }}>
        <ul class="campus-directory-place__entrances">
            @foreach ($entrances as $entrance)
                <li><strong>{{ $entrance['label'] }}</strong>@if ($entrance['arrival'] !== null): {{ $entrance['arrival'] }}@endif</li>
            @endforeach
        </ul>
    @endif

    @if ($directoryUrl !== null)
        <p><a href="{{ $directoryUrl }}">Back to the campus directory</a></p>
    @endif
</article>
