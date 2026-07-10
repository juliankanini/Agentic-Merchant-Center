<?php
/**
 * Plugin Name: WP Markdown for Agents
 * Description: Returns Markdown when the client sends Accept: text/markdown, or when ?format=markdown / .md is requested.
 * Version: 0.1.0
 * Author: Julian Kanini
 */

if (!defined('ABSPATH')) {
    exit;
}

final class WP_Markdown_For_Agents
{
    private static bool $should_convert = false;

    public static function boot(): void
    {
        add_action('template_redirect', [__CLASS__, 'maybe_start_buffer'], 0);
        add_filter('redirect_canonical', [__CLASS__, 'disable_canonical_for_md'], 10, 2);
    }

    public static function disable_canonical_for_md($redirect_url, $requested_url)
    {
        if (self::request_wants_markdown()) {
            return false;
        }

        return $redirect_url;
    }

    public static function maybe_start_buffer(): void
    {
        if (!self::request_wants_markdown()) {
            return;
        }

        if (is_admin() || wp_doing_ajax() || wp_is_json_request() || is_feed() || is_robots() || is_trackback()) {
            return;
        }

        if (is_404()) {
            return;
        }

        self::$should_convert = true;

        ob_start([__CLASS__, 'convert_html_response_to_markdown']);
    }

    private static function request_wants_markdown(): bool
    {
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        $format = $_GET['format'] ?? '';

        if (stripos($accept, 'text/markdown') !== false) {
            return true;
        }

        if (strtolower((string) $format) === 'markdown') {
            return true;
        }

        $path = parse_url($uri, PHP_URL_PATH);

        if (is_string($path) && preg_match('/\.md$/i', $path)) {
            return true;
        }

        return false;
    }

    public static function convert_html_response_to_markdown(string $html): string
    {
        if (!self::$should_convert) {
            return $html;
        }

        if (http_response_code() >= 300 && http_response_code() < 400) {
            return $html;
        }

        $markdown = self::html_to_markdown($html);
        $markdown = self::add_front_matter($markdown);
        $token_estimate = self::estimate_tokens($markdown);

        if (!headers_sent()) {
            status_header(200);
            header_remove('Content-Type');
            header('Content-Type: text/markdown; charset=UTF-8');
            header('Vary: Accept', false);
            header('X-Markdown-Tokens: ' . $token_estimate);

            // Mirrors Cloudflare's default signal pattern. Adjust if your content policy differs.
            header('Content-Signal: ai-train=yes, search=yes, ai-input=yes');
        }

        return $markdown;
    }

    private static function add_front_matter(string $markdown): string
    {
        $title = wp_get_document_title();
        $url = home_url(add_query_arg([], $_SERVER['REQUEST_URI'] ?? ''));

        $front_matter = "---\n";
        $front_matter .= "title: " . self::escape_yaml($title) . "\n";
        $front_matter .= "url: " . self::escape_yaml($url) . "\n";
        $front_matter .= "---\n\n";

        return $front_matter . trim($markdown) . "\n";
    }

    private static function escape_yaml(string $value): string
    {
        $value = wp_strip_all_tags($value);
        $value = str_replace('"', '\"', $value);

        return '"' . $value . '"';
    }

    private static function estimate_tokens(string $markdown): int
    {
        $text = trim($markdown);

        if ($text === '') {
            return 0;
        }

        // Rough heuristic: English web text is often around 4 chars/token.
        return max(1, (int) ceil(strlen($text) / 4));
    }

    private static function html_to_markdown(string $html): string
    {
        libxml_use_internal_errors(true);

        $dom = new DOMDocument();

        $html = mb_convert_encoding($html, 'HTML-ENTITIES', 'UTF-8');

        $dom->loadHTML($html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);

        libxml_clear_errors();

        self::remove_unwanted_nodes($dom);

        $body = $dom->getElementsByTagName('body')->item(0);

        if ($body) {
            $markdown = self::node_to_markdown($body);
        } else {
            $markdown = self::node_to_markdown($dom);
        }

        $markdown = html_entity_decode($markdown, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $markdown = preg_replace("/[ \t]+\n/", "\n", $markdown);
        $markdown = preg_replace("/\n{3,}/", "\n\n", $markdown);

        return trim($markdown);
    }

    private static function remove_unwanted_nodes(DOMDocument $dom): void
    {
        $xpath = new DOMXPath($dom);

        $selectors = [
            '//script',
            '//style',
            '//noscript',
            '//svg',
            '//canvas',
            '//iframe',
            '//form',
            '//input',
            '//button',
            '//nav',
            '//footer',
            '//*[contains(@class, "cookie")]',
            '//*[contains(@class, "consent")]',
            '//*[contains(@class, "popup")]',
            '//*[contains(@class, "modal")]',
            '//*[contains(@class, "advert")]',
            '//*[contains(@class, "ads")]',
        ];

        foreach ($selectors as $selector) {
            $nodes = $xpath->query($selector);

            if (!$nodes) {
                continue;
            }

            foreach (iterator_to_array($nodes) as $node) {
                if ($node->parentNode) {
                    $node->parentNode->removeChild($node);
                }
            }
        }
    }

    private static function node_to_markdown(DOMNode $node): string
    {
        if ($node instanceof DOMText) {
            return preg_replace('/\s+/', ' ', $node->wholeText);
        }

        if (!$node instanceof DOMElement && !$node instanceof DOMDocument) {
            return '';
        }

        $name = strtolower($node->nodeName);
        $content = '';

        foreach ($node->childNodes as $child) {
            $content .= self::node_to_markdown($child);
        }

        $content = trim($content);

        switch ($name) {
            case 'h1':
                return "\n\n# " . $content . "\n\n";

            case 'h2':
                return "\n\n## " . $content . "\n\n";

            case 'h3':
                return "\n\n### " . $content . "\n\n";

            case 'h4':
                return "\n\n#### " . $content . "\n\n";

            case 'h5':
                return "\n\n##### " . $content . "\n\n";

            case 'h6':
                return "\n\n###### " . $content . "\n\n";

            case 'p':
                return "\n\n" . $content . "\n\n";

            case 'br':
                return "\n";

            case 'strong':
            case 'b':
                return $content !== '' ? '**' . $content . '**' : '';

            case 'em':
            case 'i':
                return $content !== '' ? '*' . $content . '*' : '';

            case 'code':
                return $content !== '' ? '`' . str_replace('`', '\`', $content) . '`' : '';

            case 'pre':
                return "\n\n```\n" . trim($node->textContent) . "\n```\n\n";

            case 'blockquote':
                $lines = preg_split('/\r\n|\r|\n/', trim($content));
                $quoted = array_map(fn($line) => '> ' . trim($line), $lines);

                return "\n\n" . implode("\n", $quoted) . "\n\n";

            case 'a':
                $href = $node->getAttribute('href');

                if ($href === '') {
                    return $content;
                }

                $href = esc_url_raw(html_entity_decode($href));

                if ($content === '') {
                    $content = $href;
                }

                return '[' . $content . '](' . $href . ')';

            case 'img':
                $alt = $node->getAttribute('alt');
                $src = $node->getAttribute('src');

                if ($src === '') {
                    return '';
                }

                return '![' . $alt . '](' . esc_url_raw($src) . ')';

            case 'ul':
                return "\n" . self::list_items_to_markdown($node, false) . "\n";

            case 'ol':
                return "\n" . self::list_items_to_markdown($node, true) . "\n";

            case 'li':
                return $content;

            case 'table':
                return self::table_to_markdown($node);

            case 'hr':
                return "\n\n---\n\n";

            case 'main':
            case 'article':
            case 'section':
            case 'div':
            case 'body':
            case '#document':
                return "\n" . $content . "\n";

            default:
                return $content;
        }
    }

    private static function list_items_to_markdown(DOMElement $list, bool $ordered): string
    {
        $lines = [];
        $index = 1;

        foreach ($list->childNodes as $child) {
            if (!$child instanceof DOMElement || strtolower($child->nodeName) !== 'li') {
                continue;
            }

            $text = trim(self::node_to_markdown($child));
            $text = preg_replace('/\n+/', "\n  ", $text);

            if ($ordered) {
                $lines[] = $index . '. ' . $text;
                $index++;
            } else {
                $lines[] = '- ' . $text;
            }
        }

        return implode("\n", $lines);
    }

    private static function table_to_markdown(DOMElement $table): string
    {
        $rows = [];

        foreach ($table->getElementsByTagName('tr') as $tr) {
            $cells = [];

            foreach ($tr->childNodes as $cell) {
                if (!$cell instanceof DOMElement) {
                    continue;
                }

                $tag = strtolower($cell->nodeName);

                if ($tag !== 'td' && $tag !== 'th') {
                    continue;
                }

                $cells[] = trim(preg_replace('/\s+/', ' ', $cell->textContent));
            }

            if ($cells) {
                $rows[] = $cells;
            }
        }

        if (!$rows) {
            return '';
        }

        $markdown = "\n\n";

        foreach ($rows as $i => $row) {
            $markdown .= '| ' . implode(' | ', array_map([__CLASS__, 'escape_table_cell'], $row)) . " |\n";

            if ($i === 0) {
                $markdown .= '| ' . implode(' | ', array_fill(0, count($row), '---')) . " |\n";
            }
        }

        return $markdown . "\n";
    }

    private static function escape_table_cell(string $value): string
    {
        return str_replace('|', '\|', $value);
    }
}

WP_Markdown_For_Agents::boot();