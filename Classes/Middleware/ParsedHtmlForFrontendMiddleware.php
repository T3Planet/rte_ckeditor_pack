<?php

declare(strict_types=1);

/**
 * This file is part of the package T3Planet/rte-ckeditor-pack.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace T3Planet\RteCkeditorPack\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use T3Planet\RteCkeditorPack\Utility\MathMlFrontendRenderer;
use T3Planet\RteCkeditorPack\Utility\RteMarkupTransformationUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;

class ParsedHtmlForFrontendMiddleware implements MiddlewareInterface
{
    /**
     * @param ServerRequestInterface $request
     * @param RequestHandlerInterface $handler
     * @return ResponseInterface
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        // BUG-02: sites without the pack site set / static TypoScript still need sanitized MathML
        // in RTE output. Enable only the MathML parseFunc_RTE settings before the page is rendered.
        $this->enableMathMlForRteParseFunc($request);
        $response = $handler->handle($request);
        if ($this->isTypeNumSet($request) === false) {
            $stream = $response->getBody();
            $stream->rewind();
            $content = $stream->getContents();
            // Visual Editor editMode embeds raw field HTML in ve-editable-rich-text.
            // Stripping comment markers there removes highlights for FormEngine parity.
            // Only skip strip for authenticated backend users in edit mode (TYPO3 12–14).
            if (!$this->isVisualEditorEditMode($request)) {
                // Only strip unescaped collaboration markers; never decode visitor-escaped
                // &lt;iframe&gt;/&lt;oembed&gt;/&lt;comment-*&gt;/&lt;suggestion-*&gt; in page HTML.
                $transformed = RteMarkupTransformationUtility::stripCollaborationMarkup($content, false);
                if ($transformed !== $content) {
                    $newBody = (new StreamFactory())->createStream($transformed);
                    $response = $response->withBody($newBody);
                }
            }
        }
        return $response;
    }

    /**
     * @param ServerRequestInterface $request
     * @return bool
     */
    protected function isTypeNumSet(ServerRequestInterface $request): bool
    {
        $routing = $request->getAttribute('routing');
        if ($routing === null || !is_object($routing) || !method_exists($routing, 'getPageType')) {
            return false;
        }

        return (int)$routing->getPageType() > 0;
    }

    private function isVisualEditorEditMode(ServerRequestInterface $request): bool
    {
        if (!isset($request->getQueryParams()['editMode'])) {
            return false;
        }

        $backendUser = $GLOBALS['BE_USER'] ?? null;

        return $backendUser instanceof BackendUserAuthentication
            && (int)($backendUser->user['uid'] ?? 0) > 0;
    }

    private const MATHML_USER_FUNC = MathMlFrontendRenderer::class . '->process';

    /**
     * Make sanitized MathML rendering available for lib.parseFunc_RTE even when the pack
     * TypoScript (site set or static template) is not included.
     *
     * Runs after "prepare-tsfe-rendering", so the compiled setup array is on the request whenever
     * the page (or its uncached _INT parts) is rendered, including TypoScript cache hits.
     * Only fills settings that are not configured, never touches lib.parseFunc, image/link
     * rendering, or an explicitly disabled htmlSanitize, and never creates lib.parseFunc_RTE.
     */
    private function enableMathMlForRteParseFunc(ServerRequestInterface $request): void
    {
        $frontendTypoScript = $request->getAttribute('frontend.typoscript');
        if (!$frontendTypoScript instanceof FrontendTypoScript || !$frontendTypoScript->hasSetup()) {
            return;
        }
        try {
            $setup = $frontendTypoScript->getSetupArray();
        } catch (\RuntimeException) {
            // Fully cached page without uncached content: nothing is rendered, nothing to configure.
            return;
        }
        if (!is_array($setup['lib.'] ?? null)) {
            return;
        }
        $lib = $setup['lib.'];
        if (!array_key_exists('parseFunc_RTE', $lib) && !is_array($lib['parseFunc_RTE.'] ?? null)) {
            return;
        }
        $rte = is_array($lib['parseFunc_RTE.'] ?? null) ? $lib['parseFunc_RTE.'] : [];
        $original = $rte;

        $this->applyMathMlParseFuncDefaults($rte);

        $encapsTagList = (string)($rte['nonTypoTagStdWrap.']['encapsLines.']['encapsTagList'] ?? '');
        if ($encapsTagList !== '' && !in_array('math', GeneralUtility::trimExplode(',', strtolower($encapsTagList), true), true)) {
            $rte['nonTypoTagStdWrap.']['encapsLines.']['encapsTagList'] = $encapsTagList . ',math';
        }

        // Lists and table cells are parsed with their own parseFunc (copied from lib.parseFunc).
        $paths = [
            ['externalBlocks.', 'ol.', 'stdWrap.'],
            ['externalBlocks.', 'ul.', 'stdWrap.'],
            ['externalBlocks.', 'table.', 'HTMLtableCells.', 'default.', 'stdWrap.'],
        ];
        foreach ($paths as $path) {
            $node = &$rte;
            $found = true;
            foreach ($path as $segment) {
                if (!is_array($node[$segment] ?? null)) {
                    $found = false;
                    break;
                }
                $node = &$node[$segment];
            }
            if ($found && (array_key_exists('parseFunc', $node) || is_array($node['parseFunc.'] ?? null))) {
                $parseFunc = is_array($node['parseFunc.'] ?? null) ? $node['parseFunc.'] : [];
                $this->applyMathMlParseFuncDefaults($parseFunc);
                $node['parseFunc.'] = $parseFunc;
            }
            unset($node);
        }

        if ($rte !== $original) {
            $setup['lib.']['parseFunc_RTE.'] = $rte;
            $frontendTypoScript->setSetupArray($setup);
        }
    }

    /**
     * @param array<string, mixed> $parseFunc
     */
    private function applyMathMlParseFuncDefaults(array &$parseFunc): void
    {
        if (trim((string)($parseFunc['nonTypoTagUserFunc'] ?? '')) === '') {
            $parseFunc['nonTypoTagUserFunc'] = self::MATHML_USER_FUNC;
        }
        // Respect an explicitly disabled sanitizer and any custom sanitizer builder.
        if (array_key_exists('htmlSanitize', $parseFunc) && !(bool)$parseFunc['htmlSanitize']) {
            return;
        }
        if (trim((string)($parseFunc['htmlSanitize.']['build'] ?? '')) === '') {
            $parseFunc['htmlSanitize.']['build'] = MathMlFrontendRenderer::class;
        }
    }
}
