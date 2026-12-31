<?php

namespace App\Support;

/**
 * The small Markdown dialect chapters are written in, turned into blocks that
 * both the PDF and the EPUB builder draw.
 *
 *   ## / ###        headings           - item / 1. item   lists
 *   > quote         quotation          ***                scene break
 *   ```tip|note|warning|exercise|summary   text box
 *   ```table        {"title","columns","rows","source"}
 *   ```chart        {"type","title","unit","items":[{"label","value"}],"source"}
 */
class BookMarkup
{
    public const BOXES = ['tip', 'note', 'warning', 'exercise', 'summary'];

    /** More columns or longer cells than this do not fit a book page or a phone: drawn as stacked cards. */
    private const MAX_COLUMNS = 4;

    private const MAX_CELL = 70;

    /** @return array<int,array<string,mixed>> */
    public static function parse(string $text): array
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", trim($text)));
        $blocks = [];
        $para = [];
        $flush = function () use (&$para, &$blocks) {
            if ($para) {
                $blocks[] = ['type' => 'p', 'text' => self::typography(implode(' ', $para))];
                $para = [];
            }
        };

        for ($i = 0, $n = count($lines); $i < $n; $i++) {
            $line = trim($lines[$i]);

            if ($line === '') {
                $flush();
            } elseif (preg_match('/^```\s*([a-z]*)\s*$/i', $line, $m)) {
                $flush();
                $body = [];
                while (++$i < $n && ! str_starts_with(trim($lines[$i]), '```')) {
                    $body[] = $lines[$i];
                }
                $block = self::fence(strtolower($m[1]), trim(implode("\n", $body)));
                if ($block) {
                    $blocks[] = $block;
                }
            } elseif (preg_match('/^(#{1,4})\s+(.+?)\s*#*$/', $line, $m)) {
                $flush();
                $blocks[] = ['type' => 'h', 'level' => strlen($m[1]) <= 2 ? 2 : 3, 'text' => self::typography(self::strip($m[2]))];
            } elseif (preg_match('/^(\*\s*\*\s*\*|-{3,}|_{3,}|#)$/', $line)) {
                $flush();
                $blocks[] = ['type' => 'break'];
            } elseif (preg_match('/^(?:[-*•]|(\d+)[.)])\s+(.+)$/', $line, $m)) {
                $flush();
                $ordered = $m[1] !== '';
                $last = count($blocks) - 1;
                // A list goes on over a blank line, so numbering does not restart
                if ($last < 0 || $blocks[$last]['type'] !== 'list' || $blocks[$last]['ordered'] !== $ordered || ($ordered && (int) $m[1] === 1)) {
                    $blocks[] = ['type' => 'list', 'ordered' => $ordered, 'items' => []];
                    $last++;
                }
                $item = $m[2];
                while ($i + 1 < $n && preg_match('/^\s{2,}\S/', $lines[$i + 1]) && ! preg_match('/^\s*(?:[-*•]|\d+[.)])\s/', $lines[$i + 1])) {
                    $item .= ' '.trim($lines[++$i]);
                }
                $blocks[$last]['items'][] = self::typography($item);
            } elseif (str_starts_with($line, '>')) {
                $flush();
                $quote = [ltrim($line, '> ')];
                while ($i + 1 < $n && str_starts_with(trim($lines[$i + 1]), '>')) {
                    $quote[] = ltrim(trim($lines[++$i]), '> ');
                }
                $blocks[] = ['type' => 'quote', 'text' => self::typography(trim(implode(' ', $quote)))];
            } else {
                $para[] = $line;
            }
        }
        $flush();

        return $blocks;
    }

    private static function fence(string $kind, string $body): ?array
    {
        if (in_array($kind, self::BOXES, true)) {
            return $body === '' ? null : ['type' => 'box', 'kind' => $kind, 'blocks' => array_values(array_filter(
                self::parse($body), fn ($b) => in_array($b['type'], ['p', 'list', 'h'], true)
            ))];
        }

        $data = json_decode($body, true);
        if ($kind === 'chart' && is_array($data)) {
            return self::chart($data);
        }
        if ($kind === 'table' && is_array($data)) {
            return self::table($data);
        }

        // Unknown fence: keep the words, never print raw JSON
        return $body !== '' && ! is_array($data) && ! in_array($kind, ['chart', 'table'], true)
            ? ['type' => 'p', 'text' => self::typography($body)] : null;
    }

    private static function chart(array $d): ?array
    {
        $items = [];
        foreach ((array) ($d['items'] ?? []) as $item) {
            if (is_array($item) && isset($item['label'], $item['value']) && is_numeric($item['value']) && $item['value'] >= 0) {
                $items[] = ['label' => self::typography(self::strip((string) $item['label'])), 'value' => (float) $item['value']];
            }
        }
        if (count($items) < 2 || array_sum(array_column($items, 'value')) <= 0) {
            return null;
        }
        $type = in_array($d['type'] ?? '', ['pie', 'bar', 'line'], true) ? $d['type'] : 'bar';
        // A pie with many slices cannot be read
        if ($type === 'pie' && count($items) > 7) {
            $type = 'bar';
        }

        return [
            'type' => 'chart', 'chart' => $type, 'items' => array_slice($items, 0, 12),
            'title' => self::typography(self::strip((string) ($d['title'] ?? ''))),
            'unit' => self::strip((string) ($d['unit'] ?? '')),
            'source' => trim((string) ($d['source'] ?? '')),
        ];
    }

    private static function table(array $d): ?array
    {
        $clean = fn ($v) => self::typography(self::strip(is_scalar($v) ? (string) $v : ''));
        $columns = array_map($clean, array_values((array) ($d['columns'] ?? [])));
        $count = count($columns);
        $rows = [];
        foreach ((array) ($d['rows'] ?? []) as $row) {
            if (is_array($row) && $count) {
                $rows[] = array_slice(array_pad(array_map($clean, array_values($row)), $count, ''), 0, $count);
            }
        }
        if ($count < 2 || ! $rows) {
            return null;
        }
        $longest = max(array_map(fn ($r) => max(array_map('mb_strlen', $r)), $rows));

        return [
            'type' => 'table', 'columns' => $columns, 'rows' => $rows,
            'cards' => $count > self::MAX_COLUMNS || ($count > 2 && $longest > self::MAX_CELL) || $longest > 160,
            'title' => $clean($d['title'] ?? ''),
            'source' => trim((string) ($d['source'] ?? '')),
        ];
    }

    /** **bold** and *italic* to HTML; everything else escaped. */
    public static function html(string $text): string
    {
        $t = htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $t = preg_replace('/_{2,}/', "\u{E000}", $t); // a blank to fill in, not a mark
        $t = preg_replace('/\*\*(.+?)\*\*/us', '<b>$1</b>', $t);
        $t = preg_replace('/(?<![\*\w])[\*_](?=\S)(.+?)(?<=\S)[\*_](?![\*\w])/us', '<i>$1</i>', $t);

        return str_replace(['**', '`', "\u{E000}"], ['', '', '________'], $t);
    }

    public static function strip(string $text): string
    {
        return trim(strip_tags(html_entity_decode(self::html($text), ENT_QUOTES | ENT_XML1, 'UTF-8')));
    }

    /** Printed quotes, dashes and ellipses. */
    public static function typography(string $t): string
    {
        $t = preg_replace('/_{2,}/', "\u{E000}", $t);
        $t = str_replace(['...', ' -- ', '--'], ['…', ' – ', '–'], $t);
        $t = preg_replace('/(^|[\s(\[{\x{2014}\x{2013}*_])"/u', '$1“', $t);
        $t = str_replace('"', '”', $t);
        $t = preg_replace("/(^|[\s(\[{\x{2014}\x{2013}“*_])'(?=\S)/u", '$1‘', $t);
        $t = str_replace("'", '’', $t);

        $t = str_replace("\u{E000}", '________', $t);

        // Emoji and other pictographs are not in book fonts and would print as boxes
        return preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}]/u', '', $t);
    }

    public static function wordCount(string $text): int
    {
        $text = preg_replace('/```(?:chart|table).*?```/s', ' ', $text);

        return preg_match_all("/[\p{L}\p{N}][\p{L}\p{N}'’\-]*/u", $text);
    }

    /** The prose alone: no charts, tables or markers. For checks that read sentences. */
    public static function plain(string $text): string
    {
        $text = preg_replace('/```(?:chart|table).*?```/s', ' ', $text);
        $text = preg_replace('/^```.*$/m', '', $text);
        $text = preg_replace('/\[S\d+\]/', '', $text);

        return trim(preg_replace('/^[#>\-\*\s]+/m', '', self::strip($text)));
    }
}
