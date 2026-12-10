<x-layouts.app>
<section class="manual-hero">
    <span class="manual-eyebrow">GWO SEVO ERP · Help centre</span>
    <h1>{{ $documentTitle }}</h1>
    <p>Browse practical guidance for the workspace, all 13 top-level menu areas, and the installed module workflows. Use the contents panel to jump to a section, or open a detailed module reference.</p>
    <p class="manual-source">The manual is rendered from the maintained files in <code>docs/</code>. User-facing workflow changes should be reflected there.</p>
</section>

@if($document === 'user-guide/README.md')
<section class="manual-module-grid" aria-label="Top-level ERP modules">
    @foreach($topLevelDocuments as $key => $title)
        <a class="manual-module-card" href="{{ route('user-manual', ['document' => $key]) }}">
            <span class="manual-module-number">{{ str_pad((string) (array_search($key, array_keys($topLevelDocuments), true) + 1), 2, '0', STR_PAD_LEFT) }}</span>
            <span><strong>{{ preg_replace('/^(?:Top-level\s+)?Module\s+\d+\s*[—:-]?\s*/iu', '', $title) }}</strong><small>Open module guide →</small></span>
        </a>
    @endforeach
</section>
@else
    <a class="manual-back" href="{{ route('user-manual') }}">← Back to complete user guide</a>
@endif

<div class="manual-layout">
    <aside class="manual-toc" aria-label="Manual contents">
        <h2>On this page</h2>
        @foreach($contents as $item)
            <a href="#{{ $item['id'] }}" data-level="{{ $item['level'] }}">{{ $item['label'] }}</a>
        @endforeach
        <details class="manual-doc-list">
            <summary>All module references ({{ count($documents) - 1 }})</summary>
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
