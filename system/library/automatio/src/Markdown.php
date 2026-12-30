<?php

declare(strict_types=1);

namespace Automatio;

/**
 * Turns the Markdown of an answer into safe HTML. Everything is escaped first and only a few
 * tags are added after that, so nothing in an answer, or on a page that was read, can add
 * its own HTML. Pictures are left out.
 */
final class Markdown
{
    /** The first line of an answer when it is a heading, as plain text, or ''. */
    public static function title(string $markdown): string
    {
        if (preg_match('/^\s*#{1,2}\s+(.+?)\s*#*\s*(?:\n|$)/', $markdown, $m)) {
            return trim(self::plain($m[1]));
        }
        return '';
    }

    /** The answer without the heading that title() returns. */
    public static function withoutTitle(string $markdown): string
    {
        return self::title($markdown) === '' ? $markdown : ltrim((string) preg_replace('/^\s*#{1,2}\s+.+?(?:\n|$)/', '', $markdown, 1));
    }

    /**
     * The answer as Markdown that carries no HTML, no pictures and no address other than http and https,
     * for a system that keeps its pages in Markdown.
     */
    public static function clean(string $markdown): string
    {
        $markdown = (string) preg_replace('~!\[[^\]]*\]\((?:[^()\n]++|\([^()\n]*+\))*+\)~', '', $markdown);
        $markdown = str_replace('<', '&lt;', $markdown);
        $markdown = (string) preg_replace('~\]\(\s*(?!https?://)[^)\n]*\)~i', '](#)', $markdown);
        return (string) preg_replace('~^(\s{0,3}\[[^\]\n]+\]:)\s*(?!https?://)\S.*$~im', '$1 #', $markdown);
    }

    public static function toHtml(string $markdown): string
    {
        // Pictures go, and so do links that held only a picture.
        $markdown = (string) preg_replace('~!\[[^\]]*\]\((?:[^()\n]++|\([^()\n]*+\))*+\)~', '', $markdown);
        $markdown = (string) preg_replace('~\[\s*\]\((?:[^()\n]++|\([^()\n]*+\))*+\)~', '', $markdown);
        $lines = preg_split('/\r\n|\r|\n/', $markdown) ?: [];
        $html = '';
        $text = [];
        $list = '';
        $count = count($lines);

        for ($i = 0; $i < $count; $i++) {
            $line = trim($lines[$i]);
            $item = null;
            if (preg_match('/^[-*+]\s+(.+)$/', $line, $m)) {
                $item = ['ul', $m[1]];
            } elseif (preg_match('/^\d{1,3}[.)]\s+(.+)$/', $line, $m)) {
                $item = ['ol', $m[1]];
            }

            if ($item !== null) {
                $html .= self::paragraph($text);
                if ($list !== $item[0]) {
                    $html .= ($list !== '' ? "</$list>\n" : '') . "<{$item[0]}>";
                    $list = $item[0];
                }
                $html .= '<li>' . self::inline($item[1]) . '</li>';
                continue;
            }
            if ($list !== '' && $line !== '' && preg_match('/^\s{2,}\S/', $lines[$i])) {
                // An indented line belongs to the list item above it.
                $html = substr($html, 0, -5) . '<br>' . self::inline($line) . '</li>';
                continue;
            }
            if ($list !== '' && $line !== '') {
                $html .= "</$list>\n";
                $list = '';
            }
            if ($line === '') {
                $html .= self::paragraph($text);
                continue;
            }
            if (preg_match('/^```/', $line)) {
                $html .= self::paragraph($text);
                $code = [];
                for ($i++; $i < $count && strncmp(trim($lines[$i]), '```', 3) !== 0; $i++) {
                    $code[] = $lines[$i];
                }
                $html .= '<pre><code>' . self::escape(implode("\n", $code)) . "</code></pre>\n";
                continue;
            }
            if (preg_match('/^(#{1,6})\s+(.+?)\s*#*$/', $line, $m)) {
                $level = min(4, max(2, strlen($m[1])));
                $html .= self::paragraph($text) . "<h$level>" . self::inline($m[2]) . "</h$level>\n";
                continue;
            }
            if (preg_match('/^(-{3,}|\*{3,}|_{3,})$/', $line)) {
                $html .= self::paragraph($text);
                continue;
            }
            if (preg_match('/^>\s?(.*)$/', $line, $m)) {
                $html .= self::paragraph($text) . '<blockquote><p>' . self::inline($m[1]) . "</p></blockquote>\n";
                continue;
            }
            if ($line[0] === '|' && isset($lines[$i + 1]) && preg_match('/^\|?[\s:|-]*-[\s:|-]*$/', trim($lines[$i + 1]))) {
                $html .= self::paragraph($text) . '<table><thead>' . self::row($line, 'th') . '</thead><tbody>';
                for ($i += 2; $i < $count && strpos(trim($lines[$i]), '|') === 0; $i++) {
                    $html .= self::row(trim($lines[$i]), 'td');
                }
                $i--;
                $html .= "</tbody></table>\n";
                continue;
            }
            $text[] = $line;
        }
        return trim($html . self::paragraph($text) . ($list !== '' ? "</$list>" : ''));
    }

    /**
     * Writes the waiting lines as one paragraph and empties the list.
     *
     * @param list<string> $text
     */
    private static function paragraph(array &$text): string
    {
        if ($text === []) {
            return '';
        }
        $html = '<p>' . implode('<br>', array_map([self::class, 'inline'], $text)) . "</p>\n";
        $text = [];
        return $html;
    }

    private static function row(string $line, string $tag): string
    {
        $html = '';
        foreach (preg_split('/(?<!\\\\)\|/', trim($line, '|')) ?: [] as $cell) {
            $html .= "<$tag>" . self::inline(str_replace('\|', '|', trim($cell))) . "</$tag>";
        }
        return "<tr>$html</tr>";
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Markdown writes a bracket or a star that is only text with a backslash before it. */
    private static function unescape(string $text): string
    {
        return (string) preg_replace('/\\\\([\\\\`*_{}\[\]()#+.!|~-])/', '$1', $text);
    }

    private static function plain(string $text): string
    {
        $text = (string) preg_replace('~\[([^\]]*)\]\([^)]*\)~', '$1', $text);
        return self::unescape(str_replace(['**', '`'], '', $text));
    }

    private static function inline(string $text): string
    {
        $links = [];
        // Links are taken out first, so that nothing below changes an address.
        $text = (string) preg_replace_callback(
            '~\[((?:\\\\.|\[[^\[\]]*\]|[^\[\]\\\\])*+)\]\((https?://(?:[^\s()]|\([^\s()]*\))+)(?:\s+"[^"]*")?\)|(https?://[^\s<>|]+[^\s<>|.,;:!?)\]*`"\'])~i',
            static function (array $m) use (&$links): string {
                $url = $m[3] ?? $m[2];
                $label = $m[1] !== '' ? $m[1] : $url;
                $links[] = '<a href="' . self::escape($url) . '" target="_blank" rel="noopener noreferrer nofollow">'
                    . self::escape(self::unescape(str_replace(['**', '`'], '', $label))) . '</a>';
                return "\x01" . (count($links) - 1) . "\x02";
            },
            str_replace(["\x01", "\x02"], '', $text)
        );
        $text = self::escape($text);
        $text = (string) preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $text);
        $text = (string) preg_replace('/(?<![*\\\\\w])\*([^*\s](?:[^*]*[^*\s])?)\*(?![*\w])/', '<em>$1</em>', $text);
        $text = (string) preg_replace('/`([^`]+)`/', '<code>$1</code>', $text);
        $text = self::unescape($text);
        return (string) preg_replace_callback(
            '/\x01(\d+)\x02/',
            static function (array $m) use ($links): string {
                return $links[(int) $m[1]];
            },
            $text
        );
    }
}
