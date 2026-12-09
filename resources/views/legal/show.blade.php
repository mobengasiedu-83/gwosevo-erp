@if(auth()->check())
<x-layouts.app :page-title="$title">
    @include('legal.document')
</x-layouts.app>
@else
<x-layouts.legal :title="$title" :description="$description">
    @include('legal.document')
</x-layouts.legal>
@endif
