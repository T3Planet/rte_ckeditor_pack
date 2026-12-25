<?php

/**
 * This file is part of the package T3Planet/rte-ckeditor-pack.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace T3Planet\RteCkeditorPack\Utility;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;

/**
 * Restores TYPO3-protected RTE embed markup for frontend output.
 */
final class RteMarkupTransformationUtility
{
    public const OEMBED_IFRAME_STYLE = 'position:absolute;top:0;left:0;width:100%;height:100%;';

    private const IFRAME_ATTRIBUTES = [
        'src',
        'title',
        'width',
        'height',
        'frameborder',
        'allow',
        'allowfullscreen',
        'loading',
        'sandbox',
        'name',
        'id',
        'class',
    ];

    public static function transform(string $content, bool $stripCollaborationMarkup = true): string
    {
        if ($stripCollaborationMarkup) {
            $content = self::stripCollaborationMarkup($content);
        }
        return self::transformEmbeds($content);
    }

    /**
     * Transform allow-listed RTE <iframe> and <oembed> tags (raw or entity-escaped outside HTML tags/attributes).
     *
     * Runs <iframe> before <oembed> so buildOembedIframe()'s controlled responsive wrapper/style is preserved
     * while user-authored <iframe> tags cannot smuggle arbitrary inline styles.
     */
    public static function transformEmbeds(string $content): string
    {
        $content = self::transformIframeTags($content);

        return self::transformOembedTags($content);
    }

    /**
     * Convert entity-encoded collaboration markers back to real tags.
     *
     * When General HTML Support or HTML processing escapes <comment-start>… as text,
     * Comments / Track Changes can no longer own the markers. Restore them before
     * the RTE loads and before persistence so the plugins keep control.
     */
    public static function restoreEscapedCollaborationMarkers(string $content): string
    {
        if (
            !str_contains($content, '&lt;comment-')
            && !str_contains($content, '&lt;suggestion-')
        ) {
            return $content;
        }

        $tags = 'comment-start|comment-end|suggestion-start|suggestion-end';

        return (string)preg_replace_callback(
            '/&lt;(\/?)(' . $tags . ')((?:(?!&[gl]t;).)*?)&gt;/is',
            static function (array $matches): string {
                $attributes = self::sanitizeCollaborationMarkerAttributes(
                    html_entity_decode($matches[3], ENT_QUOTES | ENT_HTML5, 'UTF-8')
                );

                return '<' . $matches[1] . $matches[2] . $attributes . '>';
            },
            $content
        );
    }

    /**
     * Allow only safe collaboration marker attributes (no event handlers / javascript URLs).
     */
    private static function sanitizeCollaborationMarkerAttributes(string $attributeString): string
    {
        if (trim($attributeString) === '') {
            return '';
        }

        $allowed = ['name', 'id', 'class', 'style'];
        $parsed = self::parseAttributes($attributeString);
        $parts = [];
        foreach ($parsed as $name => $value) {
            $isDataAttr = str_starts_with($name, 'data-');
            if (!in_array($name, $allowed, true) && !$isDataAttr) {
                continue;
            }
            if (str_starts_with($name, 'on')) {
                continue;
            }
            $normalized = trim($value);
            if (preg_match('#^\s*javascript:#i', $normalized) === 1) {
                continue;
            }
            $parts[] = $name . '="' . htmlspecialchars($normalized, ENT_QUOTES, 'UTF-8') . '"';
        }

        return $parts === [] ? '' : ' ' . implode(' ', $parts);
    }

    /**
     * Strip CKEditor collaboration markers for frontend and preview output.
     *
     * Insertions and other suggestions keep their text; pending deletions are removed entirely.
     */
    public static function stripCollaborationMarkup(string $content, bool $stripEscaped = true): string
    {
        if (
            stripos($content, 'comment-start') === false
            && stripos($content, 'comment-end') === false
            && stripos($content, 'suggestion-start') === false
            && stripos($content, 'suggestion-end') === false
        ) {
            return $content;
        }

        // Pending deletions are removed entirely (markers and deleted inner content).
        // Attribute lists may contain quoted values with entities (&quot;), so the escaped
        // variant must not stop at "&" - it only stops at the encoded tag end "&gt;".
        $content = self::removeOutsideHtmlTags(
            $content,
            '/<suggestion-start\b[^>]*\bname=(["\'])deletion:[^"\']*\1[^>]*>(?:<\/suggestion-start>)?.*?<suggestion-end\b[^>]*\bname=\1deletion:[^"\']*\1[^>]*>(?:<\/suggestion-end>)?/is'
        );

        $patterns = [
            '/<comment-start\b[^>]*>(?:<\/comment-start>)?/is',
            '/<comment-end\b[^>]*>(?:<\/comment-end>)?/is',
            '/<suggestion-start\b[^>]*>(?:<\/suggestion-start>)?/is',
            '/<suggestion-end\b[^>]*>(?:<\/suggestion-end>)?/is',
        ];

        if ($stripEscaped) {
            $quote = '(?:&quot;|&#0*34;|&apos;|&#0*39;|["\'])';
            $content = self::removeOutsideHtmlTags(
                $content,
                '/&lt;suggestion-start\b(?:(?!&gt;).)*?\bname\s*=\s*' . $quote . 'deletion:(?:(?!&gt;).)*&gt;(?:&lt;\/suggestion-start&gt;)?'
                . '.*?&lt;suggestion-end\b(?:(?!&gt;).)*?\bname\s*=\s*' . $quote . 'deletion:(?:(?!&gt;).)*&gt;(?:&lt;\/suggestion-end&gt;)?/is'
            );
            $patterns[] = '/&lt;comment-start\b.*?&gt;(?:&lt;\/comment-start&gt;)?/is';
            $patterns[] = '/&lt;comment-end\b.*?&gt;(?:&lt;\/comment-end&gt;)?/is';
            $patterns[] = '/&lt;suggestion-start\b.*?&gt;(?:&lt;\/suggestion-start&gt;)?/is';
            $patterns[] = '/&lt;suggestion-end\b.*?&gt;(?:&lt;\/suggestion-end&gt;)?/is';
        }

        foreach ($patterns as $pattern) {
            $content = self::removeOutsideHtmlTags($content, $pattern);
        }

        return $content;
    }

    /**
     * Remove every match of $pattern unless the match starts inside an HTML tag/attribute,
     * an HTML comment, or a raw-text element (script/style/textarea/title/xmp).
     */
    private static function removeOutsideHtmlTags(string $content, string $pattern): string
    {
        if (!preg_match_all($pattern, $content, $matches, PREG_OFFSET_CAPTURE)) {
            return $content;
        }

        $protectedRanges = self::findProtectedRanges($content);

        foreach (array_reverse($matches[0]) as $match) {
            $offset = (int)$match[1];
            // Raw markers are HTML tags themselves, so a range starting at the match is the marker,
            // not a surrounding tag. Only skip matches strictly inside a protected range.
            if (self::offsetIsInsideProtectedRange($offset, $protectedRanges)) {
                continue;
            }
            $content = substr_replace($content, '', $offset, strlen((string)$match[0]));
        }

        return $content;
    }

    /**
     * @param list<array{0: int, 1: int}> $ranges
     */
    private static function offsetIsInsideProtectedRange(int $offset, array $ranges): bool
    {
        foreach ($ranges as [$start, $end]) {
            if ($offset > $start && $offset < $end) {
                return true;
            }
            if ($start >= $offset) {
                break;
            }
        }

        return false;
    }

    /**
     * Visual Editor edit mode (?editMode plus an authenticated backend user), where
     * ve-editable-rich-text carries the editor HTML including collaboration markers.
     * Without a request (CLI, unit tests) content is treated as normal frontend output.
     */
    public static function isVisualEditorEditMode(?ServerRequestInterface $request = null): bool
    {
        $request ??= $GLOBALS['TYPO3_REQUEST'] ?? null;
        if (!$request instanceof ServerRequestInterface) {
            return false;
        }
        if (!isset($request->getQueryParams()['editMode'])) {
            return false;
        }

        $backendUser = $GLOBALS['BE_USER'] ?? null;

        return $backendUser instanceof BackendUserAuthentication
            && (int)($backendUser->user['uid'] ?? 0) > 0;
    }

    private static function transformOembedTags(string $content): string
    {
        if (!str_contains(strtolower($content), 'oembed')) {
            return $content;
        }

        $content = (string)preg_replace_callback(
            '/<oembed\\b([^>]*?)\\burl=(["\'])(.*?)\\2([^>]*)>(?:<\\/oembed>)?/is',
            static fn (array $matches): string => self::buildOembedIframe($matches[3]),
            $content
        );

        $escapedPattern = '/&lt;oembed\\b((?:(?!&[gl]t;).)*?)\\burl=(&quot;|&#34;|")(.*?)\\2((?:(?!&[gl]t;).)*?)&gt;(?:&lt;\\/oembed&gt;)?/is';

        return self::replaceOutsideHtmlTags(
            $content,
            $escapedPattern,
            static function (string $fragment) use ($escapedPattern): string {
                if (preg_match($escapedPattern, $fragment, $matches) !== 1) {
                    return $fragment;
                }
                $url = html_entity_decode($matches[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');

                return self::buildOembedIframe($url);
            }
        );
    }

    private static function transformIframeTags(string $content): string
    {
        if (!str_contains(strtolower($content), 'iframe')) {
            return $content;
        }

        $content = (string)preg_replace_callback(
            '/<iframe\\b([^>]*?)(?:>(?:<\\/iframe>)?|\\s*\\/?>)/is',
            static fn (array $matches): string => self::buildIframe($matches[1]),
            $content
        );

        $escapedPattern = '/&lt;iframe\\b((?:(?!&[gl]t;).)*?)&gt;(?:&lt;\\/iframe&gt;)?/is';

        return self::replaceOutsideHtmlTags(
            $content,
            $escapedPattern,
            static function (string $fragment) use ($escapedPattern): string {
                if (preg_match($escapedPattern, $fragment, $matches) !== 1) {
                    return $fragment;
                }
                $attributeString = html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');

                return self::buildIframe($attributeString);
            }
        );
    }

    private static function buildOembedIframe(string $url): string
    {
        $embedUrl = self::resolveOembedUrl(html_entity_decode(trim($url), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($embedUrl === '') {
            return '';
        }

        $src = htmlspecialchars($embedUrl, ENT_QUOTES, 'UTF-8');

        return '<div class="media media-oembed-content" style="position:relative;padding-bottom:56.25%;height:0;overflow:hidden;">'
            . '<iframe src="' . $src . '" style="' . self::OEMBED_IFRAME_STYLE . '" '
            . 'frameborder="0" allowfullscreen '
            . 'allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share">'
            . '</iframe></div>';
    }

    private static function buildIframe(string $attributeString): string
    {
        $attributes = self::parseAttributes($attributeString);
        $src = $attributes['src'] ?? '';
        if ($src === '' || !self::isAllowedHttpSrc($src)) {
            return '';
        }

        $hasBooleanAllowfullscreen = !isset($attributes['allowfullscreen'])
            && preg_match('/(?:^|\s)allowfullscreen(?:\s|\/?$)/i', $attributeString) === 1;

        $parts = ['<iframe'];
        foreach (self::IFRAME_ATTRIBUTES as $name) {
            if ($name === 'allowfullscreen' && $hasBooleanAllowfullscreen) {
                $parts[] = 'allowfullscreen';
                continue;
            }
            if (!isset($attributes[$name])) {
                continue;
            }

            $parts[] = $name . '="' . htmlspecialchars($attributes[$name], ENT_QUOTES, 'UTF-8') . '"';
        }
        $parts[] = '></iframe>';

        return implode(' ', $parts);
    }

    /**
     * @return array<string, string>
     */
    private static function parseAttributes(string $attributeString): array
    {
        $attributes = [];
        $pattern = '/\\b([a-zA-Z_:][\\w:.-]*)\\s*=\\s*(?:"([^"]*)"|\'([^\']*)\'|([^\\s"\'=<>`]+))/';

        if (preg_match_all($pattern, $attributeString, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $name = strtolower($match[1]);
                $value = $match[2] !== '' ? $match[2] : ($match[3] !== '' ? $match[3] : $match[4]);
                $attributes[$name] = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }

        return $attributes;
    }

    public static function isAllowedHttpSrc(string $src): bool
    {
        $src = trim(html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if (!preg_match('#^https?://#i', $src)) {
            return false;
        }

        return self::isAllowedEmbedHost($src);
    }

    private static function isAllowedEmbedHost(string $url): bool
    {
        $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));
        if ($host === '') {
            return false;
        }

        $allowedHosts = [
            'youtube.com',
            'www.youtube.com',
            'youtube-nocookie.com',
            'www.youtube-nocookie.com',
            'youtu.be',
            'player.vimeo.com',
            'vimeo.com',
            'www.vimeo.com',
            'dailymotion.com',
            'www.dailymotion.com',
            'dai.ly',
            'open.spotify.com',
        ];

        return in_array($host, $allowedHosts, true);
    }

    private static function resolveOembedUrl(string $url): string
    {
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return '';
        }

        if (preg_match('#youtube(?:-nocookie)?\\.com/embed/([\\w-]+)#i', $url) && self::isAllowedEmbedHost($url)) {
            return $url;
        }

        if (preg_match('#youtube\\.com/watch\\?v=([\\w-]+)#i', $url, $matches)) {
            return 'https://www.youtube.com/embed/' . $matches[1];
        }

        if (preg_match('#youtu\\.be/([\\w-]+)#i', $url, $matches)) {
            return 'https://www.youtube.com/embed/' . $matches[1];
        }

        if (preg_match('#youtube\\.com/shorts/([\\w-]+)#i', $url, $matches)) {
            return 'https://www.youtube.com/embed/' . $matches[1];
        }

        if (preg_match('#player\\.vimeo\\.com/video/(\\d+)#i', $url) && self::isAllowedEmbedHost($url)) {
            return $url;
        }

        if (preg_match('#vimeo\\.com/(\\d+)#i', $url, $matches)) {
            return 'https://player.vimeo.com/video/' . $matches[1];
        }

        if (preg_match('#(?:dailymotion\\.com/video/|dai\\.ly/)([\\w]+)#i', $url, $matches)) {
            return 'https://www.dailymotion.com/embed/video/' . $matches[1];
        }

        if (preg_match('#open\\.spotify\\.com/(embed/)?([\\w/]+)#i', $url, $matches)) {
            return 'https://open.spotify.com/embed/' . ltrim($matches[2], '/');
        }

        // Only allow already-embed URLs from the known host allowlist (no arbitrary /embed/).
        if (str_contains($url, '/embed/') && self::isAllowedEmbedHost($url)) {
            return $url;
        }

        return '';
    }

    /**
     * @param callable(string): string $replacer
     */
    private static function replaceOutsideHtmlTags(string $content, string $pattern, callable $replacer): string
    {
        if (!preg_match_all($pattern, $content, $matches, PREG_OFFSET_CAPTURE)) {
            return $content;
        }

        $protectedRanges = self::findProtectedRanges($content);

        foreach (array_reverse($matches[0]) as $match) {
            $fragment = (string)$match[0];
            $offset = (int)$match[1];
            if (self::offsetIsProtected($offset, $protectedRanges)) {
                continue;
            }
            $content = substr_replace($content, $replacer($fragment), $offset, strlen($fragment));
        }

        return $content;
    }

    /**
     * Locate byte ranges [start, end) that must never be rewritten:
     * HTML comments, raw-text elements (script/style/textarea/title/xmp), and HTML tags
     * (respecting single- and double-quoted attribute values).
     *
     * @return list<array{0: int, 1: int}>
     */
    private static function findProtectedRanges(string $content): array
    {
        $ranges = [];
        $len = strlen($content);
        $i = 0;

        while ($i < $len) {
            $lt = strpos($content, '<', $i);
            if ($lt === false) {
                break;
            }

            if (substr($content, $lt, 4) === '<!--') {
                $end = strpos($content, '-->', $lt + 4);
                $rangeEnd = $end === false ? $len : $end + 3;
                $ranges[] = [$lt, $rangeEnd];
                $i = $rangeEnd;
                continue;
            }

            $pos = $lt + 1;
            $quote = null;
            while ($pos < $len) {
                $ch = $content[$pos];
                if ($quote !== null) {
                    if ($ch === $quote) {
                        $quote = null;
                    }
                } elseif ($ch === '"' || $ch === "'") {
                    $quote = $ch;
                } elseif ($ch === '>') {
                    break;
                }
                $pos++;
            }

            $tagEnd = $pos < $len ? $pos + 1 : $len;
            $tagSnippet = substr($content, $lt, $tagEnd - $lt);

            if (preg_match('/^<(script|style|textarea|title|xmp)(?:\s|>|\/>)/i', $tagSnippet, $tagMatch) === 1) {
                $rawTag = strtolower($tagMatch[1]);
                if (!str_ends_with($tagSnippet, '/>')) {
                    if (preg_match('/<\/' . $rawTag . '\s*>/i', $content, $closeMatch, PREG_OFFSET_CAPTURE, $tagEnd) === 1) {
                        $rangeEnd = (int)$closeMatch[0][1] + strlen((string)$closeMatch[0][0]);
                        $ranges[] = [$lt, $rangeEnd];
                        $i = $rangeEnd;
                        continue;
                    }
                    $ranges[] = [$lt, $len];
                    break;
                }
            }

            $ranges[] = [$lt, $tagEnd];
            $i = $tagEnd;
        }

        return $ranges;
    }

    /**
     * @param list<array{0: int, 1: int}> $ranges
     */
    private static function offsetIsProtected(int $offset, array $ranges): bool
    {
        foreach ($ranges as [$start, $end]) {
            if ($offset >= $start && $offset < $end) {
                return true;
            }
            if ($start > $offset) {
                break;
            }
        }

        return false;
    }
}
