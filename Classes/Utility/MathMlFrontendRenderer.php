<?php

declare(strict_types=1);

namespace T3Planet\RteCkeditorPack\Utility;

use TYPO3\CMS\Core\Attribute\AsAllowedCallable;
use TYPO3\CMS\Core\Html\DefaultSanitizerBuilder;
use TYPO3\CMS\Core\Page\AssetCollector;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\HtmlSanitizer\Behavior;

/**
 * Frontend helper: normalize and strictly sanitize MathML so browsers/MathJax can render formulas safely.
 */
final class MathMlFrontendRenderer extends DefaultSanitizerBuilder
{
    private const WIRIS_RENDER_SVG = 'https://www.wiris.net/demo/editor/render.svg';
    public const MATHML_NAMESPACE = 'http://www.w3.org/1998/Math/MathML';

    /**
     * Strict MathML presentation/semantics element allow-list.
     * Deliberately excludes annotation-xml and all HTML/SVG elements.
     *
     * @var list<string>
     */
    public const ALLOWED_ELEMENTS = [
        'math',
        'semantics',
        'annotation',
        'mrow',
        'mi',
        'mn',
        'mo',
        'ms',
        'mtext',
        'mspace',
        'mfrac',
        'msqrt',
        'mroot',
        'msub',
        'msup',
        'msubsup',
        'munder',
        'mover',
        'munderover',
        'mtable',
        'mtr',
        'mtd',
        'menclose',
        'mstyle',
        'mpadded',
        'mphantom',
        'mfenced',
        'mmultiscripts',
        'mprescripts',
        'none',
        'merror',
        'mglyph',
        'mlabeledtr',
    ];

    /**
     * Strict MathML presentation attribute allow-list.
     * Deliberately excludes event handlers (on*), style, href, xlink:href, src, action, formaction, data-*, and id.
     *
     * @var list<string>
     */
    public const ALLOWED_ATTRIBUTES = [
        'xmlns',
        'display',
        'mathvariant',
        'mathcolor',
        'mathbackground',
        'mathsize',
        'scriptlevel',
        'displaystyle',
        'columnalign',
        'rowalign',
        'columnspacing',
        'rowspacing',
        'columnlines',
        'rowlines',
        'frame',
        'framespacing',
        'equalrows',
        'equalcolumns',
        'stretchy',
        'symmetric',
        'fence',
        'separator',
        'lspace',
        'rspace',
        'minsize',
        'maxsize',
        'accent',
        'accentunder',
        'movablelimits',
        'rowspan',
        'columnspan',
        'open',
        'close',
        'separators',
        'width',
        'height',
        'depth',
        'lquote',
        'rquote',
        'notation',
        'linethickness',
        'dir',
        'mathspace',
        'bevelled',
        'numalign',
        'denomalign',
        'subscriptshift',
        'superscriptshift',
        'voffset',
        'indentalign',
        'linebreak',
        'side',
        'minlabelspacing',
        'form',
        'largeop',
        'alttext',
        'aria-label',
        'role',
        'class',
        'encoding',
    ];

    /**
     * MIME types disallowed on <annotation encoding="...">.
     *
     * @var list<string>
     */
    private const DISALLOWED_ANNOTATION_ENCODINGS = [
        'text/html',
        'application/xhtml+xml',
        'text/xml',
        'application/xml',
        'image/svg+xml',
    ];

    /**
     * TypoScript userFunc entry point (lib.parseFunc_RTE.nonTypoTagUserFunc).
     *
     * @param string $content
     * @param array<string, mixed> $conf
     */
    #[AsAllowedCallable]
    public function process(string $content, array $conf = []): string
    {
        if ($content === '') {
            return $content;
        }

        $lower = strtolower($content);
        $hasMath = str_contains($lower, 'math');
        $hasEmbed = str_contains($lower, 'iframe') || str_contains($lower, 'oembed');
        $hasCollaborationMarkup = str_contains($lower, 'comment-start')
            || str_contains($lower, 'comment-end')
            || str_contains($lower, 'suggestion-start')
            || str_contains($lower, 'suggestion-end');
        if (!$hasMath && !$hasEmbed && !$hasCollaborationMarkup) {
            return $content;
        }

        // Collaboration markers are encoded as text by htmlSanitize, which runs after this userFunc,
        // so they must be removed here (inside lib.parseFunc_RTE only). Pending deletions are removed
        // first so deleted formulas/embeds are not rendered or registered. Visual Editor edit mode
        // keeps markers for FormEngine parity.
        if ($hasCollaborationMarkup && !RteMarkupTransformationUtility::isVisualEditorEditMode()) {
            $content = RteMarkupTransformationUtility::stripCollaborationMarkup($content, true);
            $lower = strtolower($content);
            $hasMath = str_contains($lower, 'math');
            $hasEmbed = str_contains($lower, 'iframe') || str_contains($lower, 'oembed');
            if (!$hasMath && !$hasEmbed) {
                return $content;
            }
        }

        if ($hasEmbed) {
            $content = RteMarkupTransformationUtility::transformEmbeds($content);
        }

        if (!$hasMath) {
            return $content;
        }

        $content = $this->normalizeMathMarkup($content);
        $hasMathElement = false;

        // Ensure xmlns/display so MathJax/browsers treat real MathML elements as MathML.
        // Do not rewrite a <math> that only appears inside an attribute value, comment, or raw-text element.
        $content = $this->replaceOutsideHtmlTags(
            $content,
            '/<math\b([^>]*)>/i',
            static function (string $fragment) use (&$hasMathElement): string {
                if (!preg_match('/<math\b([^>]*)>/i', $fragment, $matches)) {
                    return $fragment;
                }
                $hasMathElement = true;
                $attrs = $matches[1] ?? '';
                if (stripos($attrs, 'xmlns=') === false) {
                    $attrs .= ' xmlns="' . self::MATHML_NAMESPACE . '"';
                }
                if (stripos($attrs, 'display=') === false) {
                    $attrs .= ' display="inline"';
                }

                return '<math' . $attrs . '>';
            }
        );

        if ($hasMathElement) {
            $this->registerFrontendAsset();
        }

        return $content;
    }

    public function prepareForBackendPreview(string $content): string
    {
        if ($content === '' || !$this->containsMathMarkup($content)) {
            return $content;
        }

        $content = $this->normalizeMathMarkup($content);

        return $this->replaceOutsideHtmlTags(
            $content,
            '/<math\b[^>]*>.*?<\/math>/is',
            function (string $fragment): string {
                $sanitized = $this->sanitizeMathMlFragment($fragment);
                if (!str_starts_with(strtolower($sanitized), '<math')) {
                    return $sanitized;
                }

                $mathml = $this->stripWirisEditorAnnotations($sanitized);
                $isChemistry = (bool)preg_match('/\bclass\s*=\s*["\x27][^"\x27]*wrs_chemistry/i', $sanitized)
                    || str_contains($mathml, 'wrs_chemistry');
                $src = self::WIRIS_RENDER_SVG . '?' . http_build_query([
                    'mml' => $mathml,
                ], '', '&', PHP_QUERY_RFC3986);
                $modifier = $isChemistry ? 'chem' : 'math';

                return sprintf(
                    '<span class="rte-ckeditor-pack-formula rte-ckeditor-pack-formula--%s">'
                    . '<img class="Wirisformula" src="%s" alt="%s" role="math" loading="lazy" decoding="async" />'
                    . '</span>',
                    $modifier,
                    htmlspecialchars($src, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                    htmlspecialchars($this->buildAccessibleAlt($mathml), ENT_QUOTES | ENT_HTML5, 'UTF-8')
                );
            }
        );
    }

    public function containsMathMarkup(string $content): bool
    {
        return (bool)preg_match('/<math\b|&lt;math\b|«math\b/iu', $content);
    }

    public function normalizeMathMarkup(string $content): string
    {
        // Branch 1: Restore MathML that was HTML-escaped into visible text, then strictly sanitize.
        // Skip matches inside HTML tags, comments, or raw-text elements so Wiris data-mathml attributes stay intact.
        $content = $this->replaceOutsideHtmlTags(
            $content,
            '/&lt;math\b[\s\S]*?&lt;\/math&gt;/i',
            function (string $fragment): string {
                $decoded = html_entity_decode($fragment, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $sanitized = $this->sanitizeMathMlFragment($decoded);
                if (str_starts_with(strtolower($sanitized), '<math')) {
                    return $sanitized;
                }

                if (preg_match('/<!(?:DOCTYPE|ENTITY)\b/i', $decoded) === 1) {
                    return $sanitized;
                }

                // Fallback for single-escaped inner XML operators (e.g. TYPO3 v12 htmlSpecialChars=2):
                // decode only escaped tag markup while preserving text-node entities like &lt; and &amp;.
                $tagDecoded = $this->decodeEscapedMathTagsOnly($fragment);
                if ($tagDecoded !== $decoded) {
                    $fallbackSanitized = $this->sanitizeMathMlFragment($tagDecoded);
                    if (str_starts_with(strtolower($fallbackSanitized), '<math')) {
                        return $fallbackSanitized;
                    }
                }

                return $sanitized;
            }
        );

        // Branch 2: Decode Wiris SafeXML guillemet notation, then strictly sanitize.
        if (str_contains($content, '«math') || str_contains($content, '«MATH')) {
            $content = $this->replaceOutsideHtmlTags(
                $content,
                '/«math\b[^»]*».*?«\/math»/isu',
                function (string $fragment): string {
                    $decoded = str_replace(
                        ['«', '»', '¨', '§', '`'],
                        ['<', '>', '"', '&', "'"],
                        $fragment
                    );
                    return $this->sanitizeMathMlFragment($decoded);
                }
            );
        }

        // Branch 3: Sanitize raw <math>...</math> blocks present directly in the content.
        if (stripos($content, 'math') !== false) {
            $content = $this->replaceOutsideHtmlTags(
                $content,
                '/<(?:[A-Za-z_][\w.-]*:)?math\b[^>]*>.*?<\/(?:[A-Za-z_][\w.-]*:)?math\s*>/is',
                function (string $fragment): string {
                    return $this->sanitizeMathMlFragment($fragment);
                }
            );
        }

        return $content;
    }

    /**
     * Strictly parse and re-serialize a MathML fragment using an element/attribute allow-list.
     * Fails closed by returning HTML-escaped text if the fragment is malformed, contains DTD/ENTITY
     * declarations, or does not have a <math> root element.
     */
    public function sanitizeMathMlFragment(string $fragment): string
    {
        $trimmed = trim($fragment);
        if ($trimmed === '') {
            return '';
        }

        if (preg_match('/<!(?:DOCTYPE|ENTITY)\b/i', $trimmed) === 1) {
            return htmlspecialchars($fragment, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        $xmlForParser = $this->normalizeHtmlEntitiesForXml($trimmed);

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $previousUseInternalErrors = libxml_use_internal_errors(true);
        try {
            $loaded = $dom->loadXML($xmlForParser, LIBXML_NONET | LIBXML_COMPACT);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousUseInternalErrors);
        }

        $root = $dom->documentElement;
        if (!$loaded || !$root instanceof \DOMElement) {
            return htmlspecialchars($fragment, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        if (strtolower($root->localName) !== 'math') {
            return htmlspecialchars($fragment, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        if ($root->namespaceURI !== null && $root->namespaceURI !== '' && $root->namespaceURI !== self::MATHML_NAMESPACE) {
            return htmlspecialchars($fragment, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return $this->serializeSanitizedElement($root);
    }

    /**
     * Decode only HTML-escaped XML tags (&lt;tag ...&gt; and &lt;/tag&gt;) while keeping
     * entity-encoded text content such as &lt;, &gt;, and &amp; intact for strict XML parsing.
     */
    private function decodeEscapedMathTagsOnly(string $fragment): string
    {
        return preg_replace_callback(
            '/&lt;(\/?[A-Za-z_][\w:.-]*(?:\s+(?:(?!&(?:lt|gt);).)*?)?\s*\/?)&gt;/s',
            static function (array $matches): string {
                $inner = str_replace(
                    ['&quot;', '&#039;', '&#39;', '&apos;'],
                    ['"', "'", "'", "'"],
                    $matches[1]
                );
                return '<' . $inner . '>';
            },
            $fragment
        ) ?? $fragment;
    }

    /**
     * Convert HTML5 named entities (such as &nbsp;, &times;, &le;) to XML-safe numeric character
     * references while keeping XML's 5 predefined entities (&amp;, &lt;, &gt;, &quot;, &apos;)
     * and re-escaping any entity that decodes to XML syntax characters (e.g. &LT;, &GT;, &AMP;).
     */
    private function normalizeHtmlEntitiesForXml(string $xml): string
    {
        if (!str_contains($xml, '&')) {
            return $xml;
        }

        return preg_replace_callback(
            '/&([A-Za-z][A-Za-z0-9]{1,31});/',
            static function (array $matches): string {
                $entity = $matches[0];
                $name = $matches[1];
                if (in_array($name, ['amp', 'lt', 'gt', 'quot', 'apos'], true)) {
                    return $entity;
                }

                $decoded = html_entity_decode($entity, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if ($decoded === $entity) {
                    return $entity;
                }

                $chars = preg_split('//u', $decoded, -1, PREG_SPLIT_NO_EMPTY);
                if (!is_array($chars) || $chars === []) {
                    return $entity;
                }

                $replacement = '';
                foreach ($chars as $char) {
                    if ($char === '<') {
                        $replacement .= '&lt;';
                        continue;
                    }
                    if ($char === '>') {
                        $replacement .= '&gt;';
                        continue;
                    }
                    if ($char === '&') {
                        $replacement .= '&amp;';
                        continue;
                    }
                    if ($char === '"') {
                        $replacement .= '&quot;';
                        continue;
                    }
                    if ($char === "'") {
                        $replacement .= '&apos;';
                        continue;
                    }

                    $codepoint = mb_ord($char, 'UTF-8');
                    $isValidXml10Char = $codepoint === 0x9
                        || $codepoint === 0xA
                        || $codepoint === 0xD
                        || ($codepoint >= 0x20 && $codepoint <= 0xD7FF)
                        || ($codepoint >= 0xE000 && $codepoint <= 0xFFFD)
                        || ($codepoint >= 0x10000 && $codepoint <= 0x10FFFF);
                    if (!$isValidXml10Char) {
                        return $entity;
                    }

                    $replacement .= sprintf('&#x%X;', $codepoint);
                }

                return $replacement;
            },
            $xml
        ) ?? $xml;
    }

    private function serializeSanitizedElement(\DOMElement $element): string
    {
        $tag = strtolower($element->localName);
        if (!in_array($tag, self::ALLOWED_ELEMENTS, true)) {
            return '';
        }

        $sanitizedAttrs = [];
        if ($tag === 'math' && $element->namespaceURI === self::MATHML_NAMESPACE) {
            $sanitizedAttrs['xmlns'] = self::MATHML_NAMESPACE;
        }

        if ($element->hasAttributes()) {
            foreach ($element->attributes as $attribute) {
                $attrName = strtolower($attribute->nodeName);
                $attrValue = (string)$attribute->nodeValue;
                $cleanValue = $this->sanitizeAttributeValue($tag, $attrName, $attrValue);
                if ($cleanValue !== null) {
                    $sanitizedAttrs[$attrName] = $cleanValue;
                }
            }
        }

        $attrString = '';
        foreach ($sanitizedAttrs as $name => $value) {
            $attrString .= ' ' . $name . '="' . htmlspecialchars($value, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8') . '"';
        }

        $childrenHtml = '';
        if ($tag === 'annotation') {
            foreach ($element->childNodes as $child) {
                if ($child instanceof \DOMText || $child instanceof \DOMCdataSection) {
                    $childrenHtml .= htmlspecialchars((string)$child->nodeValue, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
                }
            }
        } else {
            foreach ($element->childNodes as $child) {
                if ($child instanceof \DOMElement) {
                    $childrenHtml .= $this->serializeSanitizedElement($child);
                } elseif ($child instanceof \DOMText || $child instanceof \DOMCdataSection) {
                    $childrenHtml .= htmlspecialchars((string)$child->nodeValue, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
                }
            }
        }

        return '<' . $tag . $attrString . '>' . $childrenHtml . '</' . $tag . '>';
    }

    private function sanitizeAttributeValue(string $tag, string $attrName, string $value): ?string
    {
        if (
            str_starts_with($attrName, 'on')
            || str_starts_with($attrName, 'data-')
            || str_starts_with($attrName, 'xlink:')
            || str_starts_with($attrName, 'xmlns:')
            || in_array($attrName, ['style', 'href', 'src', 'action', 'formaction', 'id'], true)
            || !in_array($attrName, self::ALLOWED_ATTRIBUTES, true)
        ) {
            return null;
        }

        $normalizedForSchemeCheck = strtolower(preg_replace('/[\x00-\x20]+/', '', $value) ?? $value);
        if (
            str_contains($normalizedForSchemeCheck, 'javascript:')
            || str_contains($normalizedForSchemeCheck, 'vbscript:')
            || str_contains($normalizedForSchemeCheck, 'data:')
        ) {
            return null;
        }

        if ($attrName === 'xmlns') {
            return $value === self::MATHML_NAMESPACE ? self::MATHML_NAMESPACE : null;
        }

        if ($attrName === 'display') {
            $lower = strtolower(trim($value));
            return in_array($lower, ['inline', 'block'], true) ? $lower : null;
        }

        if ($attrName === 'class') {
            $tokens = preg_split('/\s+/', trim($value)) ?: [];
            $safeTokens = array_values(array_filter(
                $tokens,
                static fn (string $token): bool => preg_match('/^wrs_[a-z0-9_-]+$/i', $token) === 1
            ));
            return $safeTokens !== [] ? implode(' ', $safeTokens) : null;
        }

        if ($attrName === 'encoding') {
            if ($tag !== 'annotation') {
                return null;
            }
            $trimmed = trim($value);
            if (preg_match('/^[a-z0-9.+_-]+\/[a-z0-9.+_-]+$/i', $trimmed) !== 1) {
                return null;
            }
            if (in_array(strtolower($trimmed), self::DISALLOWED_ANNOTATION_ENCODINGS, true)) {
                return null;
            }
            return $trimmed;
        }

        return $value;
    }

    /**
     * @param callable(string): string $replacer
     */
    private function replaceOutsideHtmlTags(string $content, string $pattern, callable $replacer): string
    {
        if (!preg_match_all($pattern, $content, $matches, PREG_OFFSET_CAPTURE)) {
            return $content;
        }

        $protectedRanges = $this->findProtectedRanges($content);

        foreach (array_reverse($matches[0]) as $match) {
            $fragment = (string)$match[0];
            $offset = (int)$match[1];
            if ($this->offsetIsProtected($offset, $protectedRanges)) {
                continue;
            }
            $content = substr_replace($content, $replacer($fragment), $offset, strlen($fragment));
        }

        return $content;
    }

    /**
     * Locate byte ranges [start, end) that should never be rewritten:
     * HTML comments, raw-text elements (script/style/textarea/title/xmp), and HTML tags
     * (respecting single- and double-quoted attribute values that may contain ">").
     *
     * @return list<array{0: int, 1: int}>
     */
    private function findProtectedRanges(string $content): array
    {
        $ranges = [];
        $len = strlen($content);
        $i = 0;

        while ($i < $len) {
            $lt = strpos($content, '<', $i);
            if ($lt === false) {
                break;
            }

            // HTML comment: <!-- ... -->
            if (substr($content, $lt, 4) === '<!--') {
                $end = strpos($content, '-->', $lt + 4);
                $rangeEnd = $end === false ? $len : $end + 3;
                $ranges[] = [$lt, $rangeEnd];
                $i = $rangeEnd;
                continue;
            }

            // Scan tag while respecting quoted attribute values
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

            // Raw-text elements: skip everything through their closing tag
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
    private function offsetIsProtected(int $offset, array $ranges): bool
    {
        foreach ($ranges as [$start, $end]) {
            if ($start >= $offset) {
                return false;
            }
            if ($offset < $end) {
                return true;
            }
        }

        return false;
    }

    private function registerFrontendAsset(): void
    {
        if (!class_exists(AssetCollector::class) || !class_exists(GeneralUtility::class)) {
            return;
        }

        try {
            $assetCollector = GeneralUtility::makeInstance(AssetCollector::class);
            $assetCollector->addJavaScript(
                'rte-ckeditor-pack-mathml-viewer',
                'EXT:rte_ckeditor_pack/Resources/Public/JavaScript/Frontend/mathml-viewer.js',
                [
                    'async' => 'async',
                    'data-rte-ckeditor-pack-mathjax-loader' => '1',
                ]
            );
        } catch (\Throwable) {
            // Safe no-op outside a bootstrapped TYPO3 container (e.g. unit tests).
        }
    }

    public function stripWirisEditorAnnotations(string $mathml): string
    {
        $mathml = preg_replace(
            '/<annotation\b[^>]*encoding=["\x27]application\/vnd\.wiris\.mtweb-params\+json["\x27][^>]*>.*?<\/annotation>/is',
            '',
            $mathml
        ) ?? $mathml;

        $mathml = preg_replace(
            '/<semantics>\s*(.*?)\s*<\/semantics>/is',
            '$1',
            $mathml
        ) ?? $mathml;

        return trim($mathml);
    }

    private function buildAccessibleAlt(string $mathml): string
    {
        $text = strip_tags($mathml);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
        $text = trim($text);

        return $text !== '' ? $text : 'Formula';
    }

    /**
     * Extends TYPO3's DefaultSanitizerBuilder with a strict MathML allow-list
     * for RTE output rendered via lib.parseFunc_RTE (lib.parseFunc_RTE.htmlSanitize.build).
     */
    private ?Behavior $mathBehavior = null;

    protected function createBehavior(): Behavior
    {
        if ($this->mathBehavior !== null) {
            return $this->mathBehavior;
        }

        $behavior = parent::createBehavior();

        $commonAttrs = [];
        foreach (self::ALLOWED_ATTRIBUTES as $attrName) {
            if ($attrName === 'xmlns') {
                $commonAttrs[] = (new Behavior\Attr('xmlns'))
                    ->addValues(new Behavior\DatasetAttrValue(self::MATHML_NAMESPACE));
                continue;
            }
            if ($attrName === 'display') {
                $commonAttrs[] = (new Behavior\Attr('display'))
                    ->addValues(new Behavior\DatasetAttrValue('inline', 'block'));
                continue;
            }
            if ($attrName === 'class') {
                $commonAttrs[] = (new Behavior\Attr('class'))
                    ->addValues(new Behavior\RegExpAttrValue('/^(?:wrs_[a-z0-9_-]+(?:\s+wrs_[a-z0-9_-]+)*)$/i'));
                continue;
            }
            if ($attrName === 'encoding') {
                continue;
            }
            $commonAttrs[] = new Behavior\Attr($attrName);
        }

        $annotationEncodingAttr = (new Behavior\Attr('encoding'))
            ->addValues(new Behavior\RegExpAttrValue('/^(?!text\/html$|application\/xhtml\+xml$|text\/xml$|application\/xml$|image\/svg\+xml$)[a-z0-9.+_-]+\/[a-z0-9.+_-]+$/i'));

        $nodes = [];
        foreach (self::ALLOWED_ELEMENTS as $tagName) {
            $tag = (new Behavior\Tag($tagName, Behavior\Tag::ALLOW_CHILDREN))
                ->addAttrs(...$commonAttrs);
            if ($tagName === 'annotation') {
                $tag = $tag->addAttrs($annotationEncodingAttr);
            }
            $nodes[] = $tag;
        }

        // Allow strictly host-allowlisted RTE embeds (<iframe> / <oembed> output) inside lib.parseFunc_RTE only.
        // Mandatory src check purges any iframe with a missing, javascript:, or non-allowlisted host.
        // Style is restricted to buildOembedIframe()'s controlled responsive positioning string.
        $iframeAttrs = [
            (new Behavior\Attr('src', Behavior\Attr::MANDATORY))
                ->addValues(new Behavior\ClosureAttrValue(
                    static fn (string $value): bool => RteMarkupTransformationUtility::isAllowedHttpSrc($value)
                )),
            new Behavior\Attr('title'),
            new Behavior\Attr('width'),
            new Behavior\Attr('height'),
            new Behavior\Attr('frameborder'),
            new Behavior\Attr('allow'),
            (new Behavior\Attr('allowfullscreen'))
                ->addValues(new Behavior\DatasetAttrValue('', 'allowfullscreen', 'true')),
            new Behavior\Attr('loading'),
            new Behavior\Attr('sandbox'),
            new Behavior\Attr('name'),
            new Behavior\Attr('id'),
            new Behavior\Attr('class'),
            (new Behavior\Attr('style'))
                ->addValues(new Behavior\DatasetAttrValue(RteMarkupTransformationUtility::OEMBED_IFRAME_STYLE)),
        ];
        $nodes[] = (new Behavior\Tag('iframe', Behavior\Tag::PURGE_WITHOUT_ATTRS))
            ->addAttrs(...$iframeAttrs);

        $this->mathBehavior = $behavior
            ->withName('rte-ckeditor-pack-mathml')
            ->withNodes(...$nodes);

        return $this->mathBehavior;
    }
}
