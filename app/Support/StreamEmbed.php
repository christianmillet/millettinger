<?php

namespace App\Support;

/**
 * Turns a stream link into something the event page can play inline. YouTube
 * (live or not) and Vimeo embed; Zoom, Meet, FaceTime and anything else stay
 * a "Join" button, since those can't be framed.
 */
class StreamEmbed
{
    public static function for(?string $url): ?string
    {
        if (blank($url)) {
            return null;
        }

        $parts = parse_url($url);
        $host = strtolower(preg_replace('/^www\./', '', $parts['host'] ?? ''));
        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $query);

        if ($host === 'youtu.be') {
            $id = trim($path, '/');
        } elseif (in_array($host, ['youtube.com', 'm.youtube.com'], true)) {
            $id = $query['v'] ?? (preg_match('#^/(live|embed|shorts)/([\w-]+)#', $path, $m) ? $m[2] : null);
        } elseif ($host === 'vimeo.com' && preg_match('#^/(\d+)#', $path, $m)) {
            return "https://player.vimeo.com/video/{$m[1]}";
        }

        return isset($id) && preg_match('/^[\w-]{6,}$/', (string) $id) ? "https://www.youtube-nocookie.com/embed/{$id}" : null;
    }
}
