@if($paginator->hasPages())
    <nav class="inspection-pagination" aria-label="{{ $paginationLabel ?? 'Halaman antrean pemeriksaan' }}">
        <p>
            @if($paginator->count())
                Menampilkan {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} dari {{ $paginator->total() }} pengajuan
            @endif
        </p>
        <ul>
            @if(! $paginator->onFirstPage())
                <li><a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Halaman sebelumnya">‹</a></li>
            @endif

            @foreach($elements as $element)
                @if(is_string($element))
                    <li><span aria-hidden="true">{{ $element }}</span></li>
                @else
                    @foreach($element as $page => $url)
                        @if($page === $paginator->currentPage())
                            <li><span aria-current="page" aria-label="Halaman {{ $page }}">{{ $page }}</span></li>
                        @else
                            <li><a href="{{ $url }}" aria-label="Halaman {{ $page }}">{{ $page }}</a></li>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if($paginator->hasMorePages())
                <li><a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Halaman berikutnya">›</a></li>
            @endif
        </ul>
    </nav>
@endif
