<x-layouts.app>
@if($document !== 'user-guide/README.md')
    <a class="manual-back" href="{{ route('user-manual') }}">← Back to user guide</a>
@endif
<section class="manual-hero">
    <h1>{{ $documentTitle }}</h1>
    @if($document === 'user-guide/README.md')
        <nav class="manual-shortcuts" aria-label="Guide shortcuts">
            <a href="#start-by-role">Start by role</a>
            <a href="#getting-started-and-navigation">Getting started</a>
            <a href="#troubleshooting">Troubleshooting</a>
        </nav>
    @endif
</section>

@if($document === 'user-guide/README.md')
<section class="manual-modules" aria-labelledby="manual-modules-title">
    <h2 id="manual-modules-title">Module guides</h2>
    <div class="manual-module-grid">
        @foreach($topLevelDocuments as $key => $title)
            <a class="manual-module-card" href="{{ route('user-manual', ['document' => $key]) }}">
                <strong>{{ preg_replace('/^(?:Top-level\s+)?Module\s+\d+\s*[—:-]?\s*/iu', '', $title) }}</strong>
            </a>
        @endforeach
    </div>
</section>
@endif

<div class="manual-layout">
    <aside class="manual-toc" aria-label="Manual contents">
        <h2>On this page</h2>
        @foreach($contents as $item)
            <a href="#{{ $item['id'] }}" data-level="{{ $item['level'] }}">{{ $item['label'] }}</a>
        @endforeach
        <details class="manual-doc-list">
            <summary>Module references</summary>
            @foreach($documents as $key => $title)
                @if($key !== 'user-guide/README.md' && $key !== $document)
                    <a href="{{ route('user-manual', ['document' => $key]) }}">{{ $title }}</a>
                @endif
            @endforeach
        </details>
    </aside>
    <article class="manual-prose">{!! $html !!}</article>
</div>
</x-layouts.app>
