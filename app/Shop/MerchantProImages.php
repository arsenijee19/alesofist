<?php

namespace App\Shop;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class MerchantProImages
{
    private const MAX_SIZE = 8 * 1024 * 1024;
    private const HOSTS = ['f.cdnmp.net', 's.cdnmpro.com', 'cdn.merchantpro.com'];

    public function capture(array $images): array
    {
        $gallery = [];
        foreach ($images as $image) {
            $url = $image['url'] ?? null;
            $parts = is_string($url) ? parse_url($url) : false;
            if (!$parts || ($parts['scheme'] ?? '') !== 'https'
                || !in_array(strtolower($parts['host'] ?? ''), self::HOSTS, true)
                || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])) {
                continue;
            }

            $key = hash('sha256', $url);
            $path = 'merchantpro/images/'.$key;
            if (!Storage::disk('local')->exists($path)) {
                $response = Http::withoutRedirecting()->connectTimeout(4)->timeout(12)
                    ->withOptions(['stream' => true])->get($url);
                if (!$response->successful()) {
                    throw new RuntimeException('CDN slika nije dostupna.');
                }

                $stream = $response->toPsrResponse()->getBody();
                try {
                    $bytes = '';
                    while (!$stream->eof() && strlen($bytes) <= self::MAX_SIZE) {
                        $chunk = $stream->read(65536);
                        if ($chunk === '') {
                            break;
                        }
                        $bytes .= $chunk;
                    }
                    if (!$stream->eof() || strlen($bytes) > self::MAX_SIZE
                        || !in_array((new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes), ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'], true)) {
                        throw new RuntimeException('Format ili veličina dobavljačke slike nisu podržani.');
                    }
                    if (!Storage::disk('local')->put($path, $bytes)) {
                        throw new RuntimeException('Slika nije sačuvana lokalno.');
                    }
                } finally {
                    $stream->close();
                }
            }
            $gallery[] = ['key' => $key, 'caption' => $image['caption'] ?? null];
        }

        return $gallery;
    }
}
