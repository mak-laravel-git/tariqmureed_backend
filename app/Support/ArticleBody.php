<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * The story text written in the dashboard's editor, turned into the blocks the website draws. The editor toolbar
 * writes: "# / ## Heading", "> Quote", "- item" and "1. item" lists, "![alt](url)" images, "[video](url)" videos
 * and "| a | b |" tables. Everything else is a paragraph (the first one leads); bold, italic, underline and links
 * inside a paragraph are drawn by the site.
 *
 * An image or video may say how it is placed: "![alt](url){align=left size=small}" or
 * "[video](url){align=center size=full ratio=16:9 focus=50,30}". Either may also name a credit, and a video a
 * caption, in quotes when it has spaces: "{credit="Photo: TMN Sport" caption="The last over"}". "embed=yes" says that
 * the address of a video is a player taken from another site's embed code. A backslash keeps the sign after it as plain text
 * ("\# not a heading", "a \| b" inside a table cell).
 */
final class ArticleBody
{
    private const ALIGNMENTS = ['left', 'center', 'right'];

    private const SIZES = ['small', 'medium', 'full'];

    /** Shapes a video can be cropped to on the page. */
    private const RATIOS = ['16:9', '4:3', '1:1', '9:16'];

    private const IMAGE = '/^!\[([^\]]*)\]\(((?:https?:\/\/|\/)[^)\s]+)\)(?:\{([^{}\r\n]*)\})?$/';

    private const VIDEO = '/^\[video\]\(((?:https?:\/\/|\/)[^)\s]+)\)(?:\{([^{}\r\n]*)\})?$/i';

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function blocks(string $body): array
    {
        $blocks = [];

        foreach (preg_split('/\R{2,}/', trim(strip_tags($body))) ?: [] as $chunk) {
            $chunk = trim($chunk);

            if ($chunk === '') {
                continue;
            }

            $lines = preg_split('/\R/', $chunk) ?: [$chunk];

            $blocks[] = match (true) {
                (bool) preg_match('/^#{1,3} /', $chunk) => ['type' => 'heading', 'text' => trim((string) preg_replace('/^#{1,3} /', '', $chunk))],
                Str::startsWith($chunk, '> ') => ['type' => 'quote', 'text' => trim(Str::after($chunk, '> '))],
                self::allLines($lines, '/^[-*] /') => ['type' => 'list', 'ordered' => false, 'items' => self::listItems($lines, '/^[-*] /')],
                self::allLines($lines, '/^\d+[.)] /') => ['type' => 'list', 'ordered' => true, 'items' => self::listItems($lines, '/^\d+[.)] /')],
                (bool) preg_match(self::IMAGE, $chunk, $image) => ['type' => 'image', 'text' => $image[1], 'src' => $image[2], ...self::placement($image[3] ?? ''), ...self::notes($image[3] ?? '', false)],
                (bool) preg_match(self::VIDEO, $chunk, $video) => ['type' => 'video', 'text' => 'Video', 'src' => $video[1], ...self::placement($video[2] ?? ''), ...self::frame($video[2] ?? ''), ...self::notes($video[2] ?? '', true), ...self::player($video[2] ?? '')],
                self::allLines($lines, '/^\|.*\|$/') => ['type' => 'table', 'text' => '', 'rows' => self::tableRows($lines)],
                default => ['type' => 'paragraph', 'text' => preg_replace('/\s*\R\s*/', ' ', $chunk) ?? $chunk],
            };
        }

        foreach ($blocks as $index => $block) {
            if ($block['type'] === 'paragraph') {
                $blocks[$index]['type'] = 'lead';

                break;
            }
        }

        return $blocks;
    }

    /**
     * The words of the story, without pictures and videos: for the excerpt and the reading time.
     */
    public static function text(string $body): string
    {
        $words = preg_replace('/^[ \t]*(?:!\[[^\]]*\]|\[video\])\([^)\r\n]*\)(?:\{[^{}\r\n]*\})?[ \t]*$/mi', '', $body) ?? $body;

        // The editor puts a backslash before a sign that must stay plain text; readers see only the sign.
        $words = preg_replace('/\\\\([[:punct:]])/', '$1', $words) ?? $words;

        return trim((string) preg_replace('/\R{3,}/', "\n\n", strip_tags($words)));
    }

    /**
     * Where the picture or video stands. Without a choice (or with an unknown one) it is centred at full width.
     *
     * @return array{align: string, size: string}
     */
    private static function placement(string $options): array
    {
        $values = self::options($options);

        return [
            'align' => in_array($values['align'] ?? '', self::ALIGNMENTS, true) ? $values['align'] : 'center',
            'size' => in_array($values['size'] ?? '', self::SIZES, true) ? $values['size'] : 'full',
        ];
    }

    /**
     * How a video is cropped: the shape, and which part of the picture stays in view (percentages across and down).
     *
     * @return array{ratio?: string, focus?: array{x: int, y: int}}
     */
    private static function frame(string $options): array
    {
        $values = self::options($options);

        if (! in_array($values['ratio'] ?? '', self::RATIOS, true)) {
            return [];
        }

        $focus = preg_match('/^(\d{1,3}),(\d{1,3})$/', $values['focus'] ?? '', $point)
            ? ['x' => min((int) $point[1], 100), 'y' => min((int) $point[2], 100)]
            : ['x' => 50, 'y' => 50];

        return ['ratio' => $values['ratio'], 'focus' => $focus];
    }

    /**
     * Marks an address taken from another site's embed code, which the website shows in a frame as it is.
     *
     * @return array{embed?: true}
     */
    private static function player(string $options): array
    {
        return (self::options($options)['embed'] ?? '') === 'yes' ? ['embed' => true] : [];
    }

    /**
     * "align=left size=small" as a list of names and values.
     *
     * @return array<string, string>
     */
    private static function options(string $options): array
    {
        preg_match_all('/([a-z]+)=(?:"([^"]*)"|(\S+))/', $options, $pairs, PREG_SET_ORDER);

        $values = [];

        foreach ($pairs as $pair) {
            $values[$pair[1]] = $pair[3] ?? $pair[2];
        }

        return $values;
    }

    /**
     * The words under a picture or video: its credit, and for a video its caption (a picture's caption is its text).
     *
     * @return array{caption?: string, credit?: string}
     */
    private static function notes(string $options, bool $withCaption): array
    {
        $values = self::options($options);

        return array_filter([
            'caption' => $withCaption ? trim($values['caption'] ?? '') : '',
            'credit' => trim($values['credit'] ?? ''),
        ], fn (string $note): bool => $note !== '');
    }

    /**
     * @param  array<int, string>  $lines
     */
    private static function allLines(array $lines, string $pattern): bool
    {
        return collect($lines)->every(fn (string $line): bool => (bool) preg_match($pattern, trim($line)));
    }

    /**
     * @param  array<int, string>  $lines
     * @return array<int, string>
     */
    private static function listItems(array $lines, string $marker): array
    {
        return array_map(fn (string $line): string => trim((string) preg_replace($marker, '', trim($line))), $lines);
    }

    /**
     * @param  array<int, string>  $lines
     * @return array<int, array<int, string>>
     */
    private static function tableRows(array $lines): array
    {
        return collect($lines)
            ->reject(fn (string $line): bool => (bool) preg_match('/^\|[\s:|-]+\|$/', trim($line)))
            // A "|" with a backslash before it belongs to the cell.
            ->map(fn (string $line): array => array_map('trim', preg_split('/(?<!\\\\)\|/', (string) preg_replace('/^\|+|(?<!\\\\)\|+$/', '', trim($line))) ?: []))
            ->values()
            ->all();
    }
}
