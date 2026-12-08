<x-layouts.app>
    <div class="page-heading">
        <div>
            <p class="eyebrow">Knowledge Bank · SharePoint</p>
            <h1>{{ $connection->name }}</h1>
            <p class="muted">Read-only view of the configured SharePoint folder.</p>
        </div>
        <a class="button secondary" href="{{ route('knowledge.sections', 'sources') }}">Back to sources</a>
    </div>

    <section class="card">
        <div class="section-heading">
            <div>
                <h2>{{ $folderName }}</h2>
                <p class="muted">Only files and folders inside this mapped folder are available here.</p>
            </div>
            @if($parentFolderId)
                <a class="button secondary" href="{{ route('knowledge.microsoft-365.browse', ['connection' => $connection->id, 'folder_id' => $parentFolderId]) }}">Up one level</a>
            @endif
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr><th>Name</th><th>Type</th><th>Size</th><th>Last modified</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse($items as $item)
                        <tr>
                            <td>
                                @if($item['is_folder'])
                                    <a class="text-link" href="{{ route('knowledge.microsoft-365.browse', ['connection' => $connection->id, 'folder_id' => $item['id']]) }}">{{ $item['name'] }}</a>
                                @else
                                    {{ $item['name'] }}
                                @endif
                            </td>
                            <td>{{ $item['is_folder'] ? 'Folder' : ($item['is_file'] ? 'File' : 'Other') }}</td>
                            <td>{{ $item['is_folder'] ? '—' : number_format($item['size'] / 1024, 1).' KB' }}</td>
                            <td>{{ $item['modified_at'] ?: '—' }}</td>
                            <td>
                                @if($item['is_file'])
                                    <a class="button secondary" href="{{ route('knowledge.microsoft-365.download', ['connection' => $connection->id, 'item_id' => $item['id']]) }}">Download</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td class="empty-state" colspan="5">This folder is empty.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.app>
