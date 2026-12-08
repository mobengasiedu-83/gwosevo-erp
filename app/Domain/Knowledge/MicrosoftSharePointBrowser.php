<?php

namespace App\Domain\Knowledge;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

class MicrosoftSharePointBrowser
{
    public function __construct(private readonly MicrosoftGraphAppClient $graph) {}

    /** @return array{folder_id:string,folder_name:string,parent_folder_id:?string,items:array<int,array{id:string,name:string,is_folder:bool,is_file:bool,size:int,modified_at:?string}>} */
    public function browse(object $connection, ?string $requestedFolderId = null): array
    {
        [$driveId, $rootFolderId] = $this->credentials($connection);
        $folderId = $requestedFolderId ?: $rootFolderId;
        $client = $this->graph->request();
        $folder = $this->item($client, $driveId, $folderId);

        if (! isset($folder['folder'])) {
            throw new RuntimeException('The selected SharePoint item is not a folder.');
        }
        if (! $this->isWithinRoot($client, $driveId, $folder, $rootFolderId)) {
            throw new RuntimeException('The requested folder is outside this SharePoint mapping.');
        }

        $parentId = $folder['parentReference']['id'] ?? null;

        return [
            'folder_id' => $folderId,
            'folder_name' => is_string($folder['name'] ?? null) ? $folder['name'] : 'SharePoint folder',
            'parent_folder_id' => $folderId === $rootFolderId || ! is_string($parentId) ? null : $parentId,
            'items' => $this->children($client, $driveId, $folderId),
        ];
    }

    public function downloadUrl(object $connection, string $itemId): string
    {
        [$driveId, $rootFolderId] = $this->credentials($connection);
        $client = $this->graph->request();
        $item = $this->item($client, $driveId, $itemId);

        if (! isset($item['file'])) {
            throw new RuntimeException('The selected SharePoint item is not a file.');
        }
        if (! $this->isWithinRoot($client, $driveId, $item, $rootFolderId)) {
            throw new RuntimeException('The requested file is outside this SharePoint mapping.');
        }

        $url = 'https://graph.microsoft.com/v1.0/drives/'.rawurlencode($driveId).'/items/'.rawurlencode($itemId).'/content';
        $response = $client->withOptions(['allow_redirects' => false])->get($url);
        if (! in_array($response->status(), [302, 307], true)) {
            throw new RuntimeException('SharePoint could not create a download link (HTTP '.$response->status().').');
        }

        $downloadUrl = $response->header('Location');
        $this->assertSafeDownloadUrl($downloadUrl);

        return $downloadUrl;
    }

    /** @return array{string,string} */
    private function credentials(object $connection): array
    {
        if (! is_string($connection->encrypted_credentials ?? null) || $connection->encrypted_credentials === '') {
            throw new RuntimeException('This SharePoint mapping has no saved drive and folder.');
        }

        try {
            $credentials = json_decode(Crypt::decryptString($connection->encrypted_credentials), true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new RuntimeException('This SharePoint mapping is invalid.', previous: $exception);
        }
        if (! is_array($credentials)) {
            throw new RuntimeException('This SharePoint mapping is invalid.');
        }

        $driveId = $credentials['drive_id'] ?? null;
        $folderId = $credentials['folder_id'] ?? null;
        if (! is_string($driveId) || $driveId === '' || ! is_string($folderId) || $folderId === '') {
            throw new RuntimeException('This SharePoint mapping is invalid.');
        }

        return [$driveId, $folderId];
    }

    /** @return array<string,mixed> */
    private function item(PendingRequest $client, string $driveId, string $itemId): array
    {
        $url = 'https://graph.microsoft.com/v1.0/drives/'.rawurlencode($driveId).'/items/'.rawurlencode($itemId)
            .'?$select=id,name,folder,file,parentReference,size,lastModifiedDateTime';
        $item = $this->get($client, $url);
        if (! is_string($item['id'] ?? null)) {
            throw new RuntimeException('Microsoft Graph returned an invalid SharePoint item.');
        }

        return $item;
    }

    /** @param array<string,mixed> $item */
    private function isWithinRoot(PendingRequest $client, string $driveId, array $item, string $rootFolderId): bool
    {
        if (hash_equals($rootFolderId, (string) $item['id'])) {
            return true;
        }

        $visited = [];
        for ($depth = 0; $depth < 32; $depth++) {
            $parentId = $item['parentReference']['id'] ?? null;
            if (! is_string($parentId) || $parentId === '' || isset($visited[$parentId])) {
                return false;
            }
            if (hash_equals($rootFolderId, $parentId)) {
                return true;
            }

            $visited[$parentId] = true;
            $item = $this->item($client, $driveId, $parentId);
            if (hash_equals($rootFolderId, $item['id'])) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int,array{id:string,name:string,is_folder:bool,is_file:bool,size:int,modified_at:?string}> */
    private function children(PendingRequest $client, string $driveId, string $folderId): array
    {
        $url = 'https://graph.microsoft.com/v1.0/drives/'.rawurlencode($driveId).'/items/'.rawurlencode($folderId).'/children'
            .'?$select=id,name,size,lastModifiedDateTime,file,folder&$top=100';
        $items = [];

        do {
            $this->assertGraphUrl($url);
            $page = $this->get($client, $url);
            $values = $page['value'] ?? null;
            if (! is_array($values)) {
                throw new RuntimeException('Microsoft Graph returned an invalid folder listing.');
            }
            foreach ($values as $item) {
                if (! is_array($item) || ! is_string($item['id'] ?? null) || ! is_string($item['name'] ?? null)) {
                    throw new RuntimeException('Microsoft Graph returned an invalid item in the folder listing.');
                }
                $items[] = [
                    'id' => $item['id'],
                    'name' => $item['name'],
                    'is_folder' => isset($item['folder']),
                    'is_file' => isset($item['file']),
                    'size' => max(0, (int) ($item['size'] ?? 0)),
                    'modified_at' => is_string($item['lastModifiedDateTime'] ?? null) ? $item['lastModifiedDateTime'] : null,
                ];
                if (count($items) > 1000) {
                    throw new RuntimeException('This folder contains more than 1,000 items. Choose a narrower SharePoint folder.');
                }
            }
            $nextLink = $page['@odata.nextLink'] ?? null;
            if ($nextLink !== null && (! is_string($nextLink) || $nextLink === '')) {
                throw new RuntimeException('Microsoft Graph returned an invalid pagination URL.');
            }
            $url = $nextLink;
        } while (is_string($url) && $url !== '');

        return $items;
    }

    /** @return array<string,mixed> */
    private function get(PendingRequest $client, string $url): array
    {
        $this->assertGraphUrl($url);
        $response = $client->get($url);
        if (! $response->successful()) {
            throw new RuntimeException('SharePoint returned HTTP '.$response->status().'. Verify the app has read access to the mapped site.');
        }
        $data = $response->json();
        if (! is_array($data)) {
            throw new RuntimeException('Microsoft Graph returned an invalid response.');
        }

        return $data;
    }

    private function assertGraphUrl(string $url): void
    {
        $parts = parse_url($url);
        if (! is_array($parts)
            || ($parts['scheme'] ?? null) !== 'https'
            || strtolower((string) ($parts['host'] ?? '')) !== 'graph.microsoft.com'
            || isset($parts['user'])
            || isset($parts['pass'])
            || (isset($parts['port']) && $parts['port'] !== 443)) {
            throw new RuntimeException('Microsoft Graph returned an unexpected pagination URL.');
        }
    }

    private function assertSafeDownloadUrl(mixed $url): void
    {
        if (! is_string($url) || $url === '') {
            throw new RuntimeException('Microsoft Graph did not return a download link.');
        }
        $parts = parse_url($url);
        if (! is_array($parts)) {
            throw new RuntimeException('Microsoft Graph returned an unexpected download host.');
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        $safeHost = $host === 'sharepoint.com'
            || str_ends_with($host, '.sharepoint.com')
            || str_ends_with($host, '.1drv.com')
            || str_ends_with($host, '.blob.core.windows.net');
        if (($parts['scheme'] ?? null) !== 'https'
            || ! $safeHost
            || isset($parts['user'])
            || isset($parts['pass'])
            || (isset($parts['port']) && $parts['port'] !== 443)) {
            throw new RuntimeException('Microsoft Graph returned an unexpected download host.');
        }
    }
}
