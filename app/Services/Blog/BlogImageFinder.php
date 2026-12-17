<?php

namespace App\Services\Blog;

use App\Support\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Finds a free photo for an auto blog post and saves it as a 1200×630 cover on the public disk.
 * Pexels when the admin has added a (free) Pexels API key, otherwise Openverse public-domain
 * images (no key needed). If nothing is found, a plain brand-colour cover with the logo is made.
 */
class BlogImageFinder
{
    private const USED_KEY = 'blog_auto_used_images';

    /**
     * @param  array<int, string>  $queries  English search words, best first
     * @return array{path: string, credit: ?string, credit_url: ?string}|null
     */
    public function find(array $queries, string $name): ?array
    {
        $queries = array_values(array_filter($queries)) ?: ['wholesale market'];
        foreach ($queries as $query) {
            foreach ($this->candidates($query) as $c) {
                if ($this->wasUsed($c['url'])) {
                    continue;
                }
                $path = $this->store($c['url'], $name);
                if ($path) {
                    $this->markUsed($c['url']);

                    return ['path' => $path, 'credit' => $c['credit'], 'credit_url' => $c['credit_url']];
                }
            }
        }

        $path = $this->brandCover($name);

        return $path ? ['path' => $path, 'credit' => null, 'credit_url' => null] : null;
    }

    /** @return array<int, array{url: string, credit: ?string, credit_url: ?string}> */
    private function candidates(string $query): array
    {
        $key = (string) Settings::get('pexels_api_key');
        try {
            if ($key !== '') {
                $r = Http::timeout(20)->withHeaders(['Authorization' => $key])
                    ->get('https://api.pexels.com/v1/search', ['query' => $query, 'orientation' => 'landscape', 'per_page' => 15]);
                if ($r->successful()) {
                    return collect($r->json('photos', []))->map(fn ($p) => [
                        'url' => (string) ($p['src']['large2x'] ?? $p['src']['large'] ?? ''),
                        'credit' => 'Pexels / '.($p['photographer'] ?? ''),
                        'credit_url' => $p['url'] ?? 'https://www.pexels.com',
                    ])->filter(fn ($c) => $c['url'] !== '')->values()->all();
                }
                Log::warning('Blog image: Pexels replied '.$r->status());
            }

            $r = Http::timeout(20)->withHeaders(['User-Agent' => 'PaikarininBlog/1.0'])
                ->get('https://api.openverse.org/v1/images/', [
                    'q' => $query, 'license' => 'cc0,pdm', 'aspect_ratio' => 'wide', 'size' => 'large', 'mature' => 'false', 'page_size' => 15,
                ]);
            if ($r->successful()) {
                return collect($r->json('results', []))->map(fn ($p) => [
                    'url' => (string) ($p['url'] ?? ''),
                    'credit' => 'Openverse'.(filled($p['creator'] ?? null) ? ' / '.$p['creator'] : ''),
                    'credit_url' => $p['foreign_landing_url'] ?? null,
                ])->filter(fn ($c) => str_starts_with($c['url'], 'https://'))->values()->all();
            }
            Log::warning('Blog image: Openverse replied '.$r->status());
        } catch (\Throwable $e) {
            Log::warning('Blog image search failed: '.$e->getMessage());
        }

        return [];
    }

    /** Downloads, checks it's a real photo, crops to 1200×630 JPEG. Returns the disk path. */
    private function store(string $url, string $name): ?string
    {
        try {
            $r = Http::timeout(30)->withHeaders(['User-Agent' => 'PaikarininBlog/1.0'])->get($url);
        } catch (\Throwable) {
            return null;
        }
        $bytes = $r->successful() ? $r->body() : '';
        if ($bytes === '' || strlen($bytes) > 15 * 1024 * 1024) {
            return null;
        }
        $info = @getimagesizefromstring($bytes);
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $info[0] < 600 || $info[1] < 300) {
            return null;
        }

        $path = 'blog/'.$this->fileName($name);
        if (function_exists('imagecreatefromstring') && ($src = @imagecreatefromstring($bytes))) {
            $jpeg = $this->cropToCover($src, $info[0], $info[1]);
            if ($jpeg !== null) {
                Storage::disk('public')->put($path, $jpeg);

                return $path;
            }
        }
        if ($info[2] !== IMAGETYPE_JPEG) {
            return null;
        }
        Storage::disk('public')->put($path, $bytes);

        return $path;
    }

    private function cropToCover(\GdImage $src, int $w, int $h): ?string
    {
        $tw = 1200;
        $th = 630;
        $scale = max($tw / $w, $th / $h);
        $cw = (int) round($tw / $scale);
        $ch = (int) round($th / $scale);
        $dst = imagecreatetruecolor($tw, $th);
        imagecopyresampled($dst, $src, 0, 0, (int) (($w - $cw) / 2), (int) (($h - $ch) / 2), $tw, $th, $cw, $ch);
        ob_start();
        imagejpeg($dst, null, 84);

        return ob_get_clean() ?: null;
    }

    /** Last resort: maroon gradient with the logo in the middle. */
    private function brandCover(string $name): ?string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }
        $img = imagecreatetruecolor(1200, 630);
        for ($y = 0; $y < 630; $y++) {
            $t = $y / 629;
            $c = imagecolorallocate($img, (int) (128 - 60 * $t), 0, (int) (20 * $t));
            imageline($img, 0, $y, 1199, $y, $c);
        }
        $logo = public_path('images/logo.png');
        if (is_file($logo) && ($l = @imagecreatefrompng($logo))) {
            $lw = imagesx($l);
            $lh = imagesy($l);
            $s = min(520 / $lw, 260 / $lh);
            $nw = (int) ($lw * $s);
            $nh = (int) ($lh * $s);
            $white = imagecolorallocate($img, 255, 255, 255);
            imagefilledrectangle($img, (int) ((1200 - $nw) / 2) - 40, (int) ((630 - $nh) / 2) - 40, (int) ((1200 + $nw) / 2) + 40, (int) ((630 + $nh) / 2) + 40, $white);
            imagecopyresampled($img, $l, (int) ((1200 - $nw) / 2), (int) ((630 - $nh) / 2), 0, 0, $nw, $nh, $lw, $lh);
        }
        ob_start();
        imagejpeg($img, null, 88);
        $jpeg = ob_get_clean();
        if (! $jpeg) {
            return null;
        }
        $path = 'blog/'.$this->fileName($name);
        Storage::disk('public')->put($path, $jpeg);

        return $path;
    }

    private function fileName(string $name): string
    {
        return (Str::limit(Str::slug($name), 50, '') ?: 'post').'-'.now()->format('Ymd').'-'.Str::lower(Str::random(5)).'.jpg';
    }

    private function wasUsed(string $url): bool
    {
        return in_array(md5($url), (array) Cache::get(self::USED_KEY, []), true);
    }

    private function markUsed(string $url): void
    {
        $used = array_slice(array_merge((array) Cache::get(self::USED_KEY, []), [md5($url)]), -500);
        Cache::forever(self::USED_KEY, $used);
    }
}
