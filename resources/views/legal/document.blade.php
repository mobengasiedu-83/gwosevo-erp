<div class="legal-shell">
    <header class="legal-heading">
        <p class="eyebrow">Legal</p>
        <h1>{{ $title }}</h1>
        <p>{{ $description }}</p>
        <p class="legal-updated">Last updated {{ $updated }}</p>
    </header>
    <div class="legal-layout">
        <aside class="legal-toc" aria-label="On this page">
            <h2>On this page</h2>
            @foreach($contents as $item)
                <a href="#{{ $item['id'] }}" data-level="{{ $item['level'] }}">{{ $item['label'] }}</a>
            @endforeach
            @foreach($documents as $slug => $item)
                @if($slug !== $document)
                    <a class="legal-switch" href="{{ $item['url'] }}">{{ $item['label'] }} →</a>
                @endif
            @endforeach
        </aside>
        <article class="legal-prose">{!! $html !!}</article>
    </div>
</div>
