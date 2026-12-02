@if(isset($currentPage))
    <ul class="pagination">
        @foreach(range(1, $totalPages) as $page)
            <li class="{{ $currentPage == $page ? 'current' : '' }}"><a href="/{{ $config->get('posts.prefix') }}{{ $page == 1 ? '' : '/page/'.$page }}">{{ $page }}</a></li>
        @endforeach
    </ul>
@endif
