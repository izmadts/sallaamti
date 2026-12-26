<?php

namespace App\Support;

use App\Models\Comment;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Wall v2 (owner, 26 Dec 2026: "social media ki wall jaisi smooth… photos, posts, comments saath nazar aa rahe hon").
 * Helpers for the Wall cards: safe text with short link chips and #tags, and
 * a two-comment preview loaded in one query per content type.
 */
class WallText
{
    /** Escaped text; long URLs become short clickable chips, #tags link to the tag filter. */
    public static function render(?string $text): string
    {
        $html = e((string) $text);

        $html = preg_replace_callback('~https?://[^\s<]+~u', function ($m) {
            $url = rtrim($m[0], '.,،۔)!?');
            $tail = substr($m[0], strlen($url));
            $raw = html_entity_decode($url, ENT_QUOTES);
            $host = preg_replace('~^www\.~', '', (string) parse_url($raw, PHP_URL_HOST));
            $path = trim((string) parse_url($raw, PHP_URL_PATH), '/');
            $label = $host . ($path !== '' ? '/' . Str::limit(urldecode($path), 22, '…') : '');
            $internal = str_ends_with($host, 'sallaamti.com');

            return '<a href="' . e($raw) . '"' . ($internal ? '' : ' target="_blank" rel="nofollow noopener"')
                . ' class="wall-link" dir="ltr">🔗 ' . e($label) . '</a>' . $tail;
        }, $html);

        $html = preg_replace_callback('~(^|\s)#([\p{L}\p{N}_]{2,40})~u', function ($m) {
            return $m[1] . '<a href="' . e(route('wall.index', ['tag' => $m[2]])) . '" class="wall-tag">#' . e($m[2]) . '</a>';
        }, $html);

        return $html;
    }

    /** Long enough to fold behind "read more". */
    public static function isLong(?string $text): bool
    {
        $text = (string) $text;

        return mb_strlen($text) > 320 || substr_count($text, "\n") > 6;
    }

    /**
     * Sets ->preview_comments (latest two top-level visible comments, newest last)
     * on every Wall item, with two queries in total.
     */
    public static function attachPreviewComments(iterable $items): void
    {
        $items = collect($items)->filter();
        $byType = $items->groupBy(fn ($i) => $i->getMorphClass());

        foreach ($byType as $type => $group) {
            $ids = $group->pluck('id')->all();
            $rows = Comment::query()
                ->where('commentable_type', $type)
                ->whereIn('commentable_id', $ids)
                ->where('status', 'visible')
                ->whereNull('parent_id')
                ->with('user:id,name,avatar')
                ->latest('id')
                ->limit(count($ids) * 6)
                ->get()
                ->groupBy('commentable_id');

            foreach ($group as $item) {
                $item->preview_comments = ($rows[$item->id] ?? collect())->take(2)->reverse()->values();
            }
        }
    }

    /** "Ali and 12 others" style line for the reaction summary. */
    public static function reactionSummary(Collection $reactions): array
    {
        $types = \App\Models\Reaction::TYPES;
        $top = $reactions->groupBy('type')->map->count()->sortDesc()->keys()->take(3)
            ->map(fn ($t) => $types[$t][0] ?? '👍')->all();

        return ['emojis' => $top, 'count' => $reactions->count()];
    }
}
