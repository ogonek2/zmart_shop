@extends('layouts.app')

@php
    $productsPayload = collect($getProducts->items())
        ->map(fn ($product) => $product->toStorefrontArray())
        ->values();
@endphp

@section('seo')
    <title>Результати пошуку: {{ $originalQuery }} - ZMART</title>
    <meta name="description" content="Результати пошуку товарів за запитом {{ $originalQuery }}">
@endsection

@section('content')
    <main class="cshop-page">
        <div class="zmart-shell">
            <nav class="cshop-page__crumbs" aria-label="Хлібні крихти">
                <a href="{{ url('/') }}"><i class="fas fa-home"></i></a>
                <span>/</span>
                <a href="{{ route('catalog') }}">Каталог</a>
                <span>/</span>
                <span>Пошук</span>
            </nav>

            <header class="cshop-page__head">
                <div>
                    <h1>Результати пошуку</h1>
                    <p>
                        За запитом: <strong>«{{ $originalQuery }}»</strong>
                        @if (!empty($getProducts) && $getProducts->count() > 0)
                            — знайдено <strong>{{ $getProducts->total() }}</strong> {{ $getProducts->total() == 1 ? 'товар' : 'товарів' }}
                        @else
                            — товари не знайдено
                        @endif
                        @if ($usedAlternative && $query !== $originalQuery)
                            <span class="zsearch__alt-hint">(показано результати для «{{ $query }}»)</span>
                        @endif
                    </p>
                </div>
            </header>

            @if (!empty($suggestions))
                <section class="zsearch__suggest">
                    <h3 class="zsearch__suggest-title">
                        <i class="fas fa-lightbulb"></i>
                        Можливо, ви мали на увазі:
                    </h3>
                    <div class="zsearch__suggest-list">
                        @foreach ($suggestions as $suggestion)
                            <a href="{{ url('/search?q=' . urlencode($suggestion)) }}" class="zsearch__suggest-item">
                                «{{ $suggestion }}»
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($getProducts->isEmpty())
                <div class="cshop__state zsearch__empty-state">
                    <i class="fas fa-search"></i>
                    <h3>Нічого не знайдено</h3>
                    <p>За вашим запитом <strong>«{{ $originalQuery }}»</strong> товари не знайдені.</p>
                    
                    <div class="zsearch__tips">
                        <h4>Поради щодо пошуку:</h4>
                        <ul>
                            <li><i class="fas fa-check"></i> Перевірте правильність написання</li>
                            <li><i class="fas fa-check"></i> Спробуйте використовувати більш загальні слова</li>
                            <li><i class="fas fa-check"></i> Використовуйте синоніми</li>
                        </ul>
                    </div>

                    <a href="{{ route('catalog') }}" class="zmart-btn-yellow">
                        <i class="fas fa-arrow-left"></i>
                        Повернутися в каталог
                    </a>
                </div>
            @else
                <div class="cshop__toolbar">
                    <div class="cshop__toolbar-left">
                        <p class="cshop__count">
                            Знайдені товари: <strong>{{ $getProducts->total() }}</strong>
                            <span class="zsearch__page-info">
                                (сторінка {{ $getProducts->currentPage() }} з {{ $getProducts->lastPage() }})
                            </span>
                        </p>
                    </div>
                    <a href="{{ route('catalog') }}" class="cshop__btn cshop__btn--ghost">
                        <i class="fas fa-arrow-left"></i>
                        До каталогу
                    </a>
                </div>

                <product-list 
                    :products="{{ json_encode($productsPayload) }}"
                    :pagination="{{ json_encode([
                        'current_page' => $getProducts->currentPage(),
                        'last_page' => $getProducts->lastPage(),
                        'per_page' => $getProducts->perPage(),
                        'total' => $getProducts->total(),
                        'from' => $getProducts->firstItem(),
                        'to' => $getProducts->lastItem(),
                    ]) }}"
                ></product-list>

                @if($getProducts->hasPages())
                    <div class="cshop__pager">
                        @if ($getProducts->onFirstPage())
                            <button class="cshop__page" disabled>
                                <i class="fas fa-chevron-left"></i>
                            </button>
                        @else
                            <a href="{{ $getProducts->previousPageUrl() }}" class="cshop__page">
                                <i class="fas fa-chevron-left"></i>
                            </a>
                        @endif

                        @php
                            $currentPage = $getProducts->currentPage();
                            $lastPage = $getProducts->lastPage();
                            $onEachSide = 2;
                            $startPage = max(1, $currentPage - $onEachSide);
                            $endPage = min($lastPage, $currentPage + $onEachSide);
                        @endphp

                        @if ($startPage > 1)
                            <a href="{{ $getProducts->url(1) }}" class="cshop__page">1</a>
                            @if ($startPage > 2)
                                <span class="cshop__page is-gap">...</span>
                            @endif
                        @endif

                        @for ($page = $startPage; $page <= $endPage; $page++)
                            @if ($page == $currentPage)
                                <span class="cshop__page is-active">{{ $page }}</span>
                            @else
                                <a href="{{ $getProducts->url($page) }}" class="cshop__page">{{ $page }}</a>
                            @endif
                        @endfor

                        @if ($endPage < $lastPage)
                            @if ($endPage < $lastPage - 1)
                                <span class="cshop__page is-gap">...</span>
                            @endif
                            <a href="{{ $getProducts->url($lastPage) }}" class="cshop__page">{{ $lastPage }}</a>
                        @endif

                        @if ($getProducts->hasMorePages())
                            <a href="{{ $getProducts->nextPageUrl() }}" class="cshop__page">
                                <i class="fas fa-chevron-right"></i>
                            </a>
                        @else
                            <button class="cshop__page" disabled>
                                <i class="fas fa-chevron-right"></i>
                            </button>
                        @endif

                        <p class="cshop__pager-info">
                            Показано {{ $getProducts->firstItem() }}-{{ $getProducts->lastItem() }} з {{ $getProducts->total() }} товарів
                        </p>
                    </div>
                @endif
            @endif
        </div>
    </main>
@endsection
