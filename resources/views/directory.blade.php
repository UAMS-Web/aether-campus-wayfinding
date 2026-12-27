{{--
    The place directory, rendered by the `{{ campus_directory }}` tag. The
    search is a plain GET form, so it works without JavaScript; the script
    replaces the results in place and the status region announces the count.
--}}
<section class="campus-directory" id="{{ $id }}" data-campus-directory aria-labelledby="{{ $id }}-heading">
    <link rel="stylesheet" href="{{ $stylesheet }}">
    <h{{ $level }} id="{{ $id }}-heading">{{ $heading }}</h{{ $level }}>

    <form class="campus-directory__form" method="get" action="{{ $action }}" role="search" aria-label="Search the {{ \Illuminate\Support\Str::lower($heading) }}" data-campus-directory-form>
        <div class="campus-directory__field">
            <label for="{{ $id }}-q">Name or keyword</label>
            <input type="search" id="{{ $id }}-q" name="q" value="{{ $search->text }}" maxlength="{{ \UAMSWeb\Aether\CampusWayfinding\Directory\DirectorySearch::MAX_LENGTH }}" autocomplete="off">
        </div>
        @if ($categories !== [])
            <div class="campus-directory__field">
                <label for="{{ $id }}-category">Category</label>
                <select id="{{ $id }}-category" name="category">
                    <option value="">All categories</option>
                    @foreach ($categories as $slug => $title)
                        <option value="{{ $slug }}" @selected($slug === $search->category)>{{ $title }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <div class="campus-directory__actions">
            <button type="submit">Search</button>
            @if ($search->active())
                <a href="{{ $action }}" data-campus-directory-clear>Show every place</a>
            @endif
        </div>
    </form>

    <p class="campus-directory__status" role="status" data-campus-directory-status>{{ $status }}</p>

    <div data-campus-directory-results>
        @if ($results === [])
            <p class="campus-directory__empty">No place matches that search. Try fewer words, another spelling, or all categories.</p>
        @else
            <ul class="campus-directory__list" aria-label="Places">
                @foreach ($results as $place)
                    <li class="campus-directory__place" data-campus-directory-place data-title="{{ $place->title }}">
                        <h{{ min(6, $level + 1) }} class="campus-directory__title">
                            @if ($links[$place->id] !== null)
                                <a href="{{ $links[$place->id] }}">{{ $place->title }}</a>
                            @else
                                {{ $place->title }}
                            @endif
                        </h{{ min(6, $level + 1) }}>
                        @php($details = array_filter([$place->category, $place->floor]))
                        @if ($details !== [])
                            <p class="campus-directory__details">{{ implode(', ', $details) }}</p>
                        @endif
                        @if ($place->description !== null)
                            <p class="campus-directory__description">{{ $place->description }}</p>
                        @endif
                        @if ($place->url !== null && $place->url !== $links[$place->id])
                            <p class="campus-directory__web"><a href="{{ $place->url }}">Web page of {{ $place->title }}</a></p>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    <script type="module" src="{{ $script }}"></script>
</section>
