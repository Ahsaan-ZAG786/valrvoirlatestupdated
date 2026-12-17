<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

final class CatalogMedia
{
    private function client()
    {
        $token = config('services.blob_token');
        abort_unless(filled($token), 503);

        return Http::withToken($token)->timeout(15)->withoutRedirecting();
    }

    public function store(UploadedFile $file, string $filename, string $mime): array
    {
        if (!app()->isProduction() && !config('services.blob_token')) {
            $file->move(public_path('uploads'), $filename);

            return ['local', '/uploads/'.$filename];
        }

        $response = $this->client()->withHeaders(['x-content-type' => $mime, 'x-access' => 'public'])
            ->withBody(fopen($file->getRealPath(), 'rb'), $mime)
            ->put('https://blob.vercel-storage.com/catalog/'.$filename);
        $url = $response->json('url');
        abort_unless($response->successful() && is_string($url) && strlen($url) <= 255
            && preg_match('~^https://[a-z0-9-]+\.public\.blob\.vercel-storage\.com/catalog/~i', $url), 502);

        return ['blob', $url];
    }

    public function remove(string $url): void
    {
        $result = $this->client()->post('https://blob.vercel-storage.com/delete', ['urls' => [$url]]);
        abort_unless($result->successful(), 502);
    }
}
