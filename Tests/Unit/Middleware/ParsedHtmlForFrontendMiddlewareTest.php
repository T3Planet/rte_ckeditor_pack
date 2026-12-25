<?php

declare(strict_types=1);

namespace T3Planet\RteCkeditorPack\Tests\Unit\Middleware;

use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use T3Planet\RteCkeditorPack\Middleware\ParsedHtmlForFrontendMiddleware;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;

final class ParsedHtmlForFrontendMiddlewareTest extends TestCase
{
    public function testMiddlewareDoesNotDecodeMathMlOrInjectMathJaxLoader(): void
    {
        $html = '<html><body>'
            . '<span class="tx-indexedsearch-info-sword-word">'
            . '&lt;math&gt;&lt;span data-repro=b1&gt;hello&lt;/span&gt;&lt;/math&gt;'
            . '</span>'
            . '<span class="tx-indexedsearch-info-sword-word">'
            . '«math»«span data-repro=¨b2¨»hello«/span»«/math»'
            . '</span>'
            . '</body></html>';

        $handler = new class ($html) implements RequestHandlerInterface {
            public function __construct(private readonly string $html) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $response = new Response();
                $response->getBody()->write($this->html);
                return $response;
            }
        };

        $middleware = new ParsedHtmlForFrontendMiddleware();
        $response = $middleware->process(new ServerRequest(), $handler);
        $body = (string)$response->getBody();

        self::assertStringContainsString('&lt;math&gt;&lt;span data-repro=b1&gt;hello&lt;/span&gt;&lt;/math&gt;', $body);
        self::assertStringContainsString('«math»«span data-repro=¨b2¨»hello«/span»«/math»', $body);
        self::assertStringNotContainsString('<math', $body);
        self::assertStringNotContainsString('<span data-repro', $body);
        self::assertStringNotContainsString('mathml-viewer.js', $body);
    }

    private function frontendTypoScript(array $setup, bool $withSetup = true): \TYPO3\CMS\Core\TypoScript\FrontendTypoScript
    {
        $ts = new \TYPO3\CMS\Core\TypoScript\FrontendTypoScript(
            new \TYPO3\CMS\Core\TypoScript\AST\Node\RootNode(),
            [],
            [],
            []
        );
        if ($withSetup) {
            $ts->setSetupTree(new \TYPO3\CMS\Core\TypoScript\AST\Node\RootNode());
            $ts->setSetupArray($setup);
        }
        return $ts;
    }

    /**
     * @param array<string, mixed> $setup
     * @return array<string, mixed>
     */
    private function runMiddleware(array $setup, bool $withSetup = true): array
    {
        $ts = $this->frontendTypoScript($setup, $withSetup);
        $seen = null;
        $handler = new class ($seen) implements RequestHandlerInterface {
            public mixed $seen = null;
            public function __construct(mixed $seen) {}
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $response = new Response();
                $response->getBody()->write('ok');
                return $response;
            }
        };
        $request = (new ServerRequest())->withAttribute('frontend.typoscript', $ts);
        (new ParsedHtmlForFrontendMiddleware())->process($request, $handler);
        return $withSetup ? $ts->getSetupArray() : [];
    }

    private function rteParseFuncSetup(): array
    {
        return [
            'lib.' => [
                'parseFunc.' => [
                    'htmlSanitize' => '1',
                ],
                'parseFunc_RTE.' => [
                    'nonTypoTagStdWrap.' => [
                        'encapsLines.' => [
                            'encapsTagList' => 'p,pre,h1,h2,h3,h4,h5,h6,hr,dt',
                        ],
                    ],
                    'externalBlocks.' => [
                        'ol.' => ['stdWrap.' => ['parseFunc' => '< lib.parseFunc']],
                        'ul.' => ['stdWrap.' => ['parseFunc' => '< lib.parseFunc']],
                        'table.' => ['HTMLtableCells.' => ['default.' => ['stdWrap.' => ['parseFunc' => '< lib.parseFunc_RTE']]]],
                    ],
                ],
            ],
        ];
    }

    public function testEnablesMathMlForRteParseFuncWhenPackTypoScriptIsNotIncluded(): void
    {
        $result = $this->runMiddleware($this->rteParseFuncSetup());
        $rte = $result['lib.']['parseFunc_RTE.'];
        $renderer = \T3Planet\RteCkeditorPack\Utility\MathMlFrontendRenderer::class;

        self::assertSame($renderer . '->process', $rte['nonTypoTagUserFunc']);
        self::assertSame($renderer, $rte['htmlSanitize.']['build']);
        self::assertSame('p,pre,h1,h2,h3,h4,h5,h6,hr,dt,math', $rte['nonTypoTagStdWrap.']['encapsLines.']['encapsTagList']);
        foreach (['ol.', 'ul.'] as $list) {
            self::assertSame($renderer . '->process', $rte['externalBlocks.'][$list]['stdWrap.']['parseFunc.']['nonTypoTagUserFunc']);
            self::assertSame($renderer, $rte['externalBlocks.'][$list]['stdWrap.']['parseFunc.']['htmlSanitize.']['build']);
        }
        $cell = $rte['externalBlocks.']['table.']['HTMLtableCells.']['default.']['stdWrap.']['parseFunc.'];
        self::assertSame($renderer . '->process', $cell['nonTypoTagUserFunc']);
        self::assertSame($renderer, $cell['htmlSanitize.']['build']);

        // Global lib.parseFunc and image/link rendering stay untouched.
        self::assertSame(['htmlSanitize' => '1'], $result['lib.']['parseFunc.']);
        self::assertArrayNotHasKey('tags.', $rte);
    }

    public function testDoesNotCreateMissingRteParseFunc(): void
    {
        $setup = ['lib.' => ['parseFunc.' => ['htmlSanitize' => '1']]];
        self::assertSame($setup, $this->runMiddleware($setup));
        self::assertSame([], $this->runMiddleware([], false));
    }

    public function testKeepsCustomOverridesAndDisabledSanitizer(): void
    {
        $setup = $this->rteParseFuncSetup();
        $setup['lib.']['parseFunc_RTE.']['nonTypoTagUserFunc'] = 'Vendor\\Custom->run';
        $setup['lib.']['parseFunc_RTE.']['htmlSanitize.']['build'] = 'Vendor\\CustomSanitizer';
        $setup['lib.']['parseFunc_RTE.']['externalBlocks.']['ol.']['stdWrap.']['parseFunc.']['nonTypoTagUserFunc'] = 'Vendor\\Custom->list';
        $result = $this->runMiddleware($setup);
        $rte = $result['lib.']['parseFunc_RTE.'];
        self::assertSame('Vendor\\Custom->run', $rte['nonTypoTagUserFunc']);
        self::assertSame('Vendor\\CustomSanitizer', $rte['htmlSanitize.']['build']);
        self::assertSame('Vendor\\Custom->list', $rte['externalBlocks.']['ol.']['stdWrap.']['parseFunc.']['nonTypoTagUserFunc']);

        $setup = $this->rteParseFuncSetup();
        $setup['lib.']['parseFunc_RTE.']['htmlSanitize'] = '0';
        $result = $this->runMiddleware($setup);
        $rte = $result['lib.']['parseFunc_RTE.'];
        self::assertSame('0', $rte['htmlSanitize']);
        self::assertArrayNotHasKey('htmlSanitize.', $rte);
    }

    public function testIsIdempotentWhenPackTypoScriptIsIncluded(): void
    {
        $once = $this->runMiddleware($this->rteParseFuncSetup());
        self::assertSame($once, $this->runMiddleware($once));
    }

    public function testMiddlewareLeavesEscapedIframeOembedAndCollaborationMarkersUntouched(): void
    {
        $html = '<html><body>'
            . '<input type="text" name="tx_indexedsearch_pi2[search][sword]" '
            . 'value="&lt;iframe src=&quot;https://www.youtube.com/embed/qa-injected&quot; '
            . 'style=&quot;position:fixed;inset:0;width:100vw;height:100vh;z-index:99999;border:8px solid red&quot; '
            . 'onload=&quot;alert(document.domain)&quot;&gt;&lt;/iframe&gt;">'
            . '<p>&lt;iframe src=&quot;https://www.youtube.com/embed/abc&quot; style=&quot;position:fixed;inset:0;z-index:99999&quot; onload=&quot;alert(1)&quot;&gt;&lt;/iframe&gt;</p>'
            . '<p>&lt;oembed url=&quot;https://www.youtube.com/watch?v=abc&quot;&gt;&lt;/oembed&gt;</p>'
            . '<p>&lt;comment-start name=&quot;x&quot; onclick=&quot;alert(1)&quot;&gt;&lt;/comment-start&gt;kept</p>'
            . '<p>&lt;suggestion-start name=&quot;deletion:1&quot;&gt;&lt;/suggestion-start&gt;kept&lt;suggestion-end name=&quot;deletion:1&quot;&gt;&lt;/suggestion-end&gt;</p>'
            . '</body></html>';

        $handler = new class ($html) implements RequestHandlerInterface {
            public function __construct(private readonly string $html) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $response = new Response();
                $response->getBody()->write($this->html);
                return $response;
            }
        };

        $response = (new ParsedHtmlForFrontendMiddleware())->process(new ServerRequest(), $handler);
        $body = (string)$response->getBody();

        self::assertSame($html, $body);
        self::assertStringNotContainsString('<iframe', $body);
        self::assertStringContainsString('&lt;comment-start', $body);
        self::assertStringContainsString('&lt;suggestion-start', $body);
    }

    public function testMiddlewareStripsUnescapedCollaborationMarkersAndRespectsVisualEditorEditMode(): void
    {
        $html = '<p>Hello <comment-start name="c1"></comment-start>world<comment-end name="c1"></comment-end>'
            . '<suggestion-start name="deletion:d1"></suggestion-start>gone<suggestion-end name="deletion:d1"></suggestion-end>'
            . ' &lt;comment-start name=&quot;visitor&quot;&gt;&lt;/comment-start&gt;</p>';

        $handler = new class ($html) implements RequestHandlerInterface {
            public function __construct(private readonly string $html) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $response = new Response();
                $response->getBody()->write($this->html);
                return $response;
            }
        };

        $normalResponse = (new ParsedHtmlForFrontendMiddleware())->process(new ServerRequest(), $handler);
        self::assertSame(
            '<p>Hello world &lt;comment-start name=&quot;visitor&quot;&gt;&lt;/comment-start&gt;</p>',
            (string)$normalResponse->getBody()
        );

        $previousBeUser = $GLOBALS['BE_USER'] ?? null;
        try {
            $beUser = $this->getMockBuilder(\TYPO3\CMS\Core\Authentication\BackendUserAuthentication::class)
                ->disableOriginalConstructor()
                ->getMock();
            $beUser->user = ['uid' => 1];
            $GLOBALS['BE_USER'] = $beUser;

            $editRequest = (new ServerRequest())->withQueryParams(['editMode' => '1']);
            $editResponse = (new ParsedHtmlForFrontendMiddleware())->process($editRequest, $handler);
            self::assertSame($html, (string)$editResponse->getBody());
        } finally {
            if ($previousBeUser === null) {
                unset($GLOBALS['BE_USER']);
            } else {
                $GLOBALS['BE_USER'] = $previousBeUser;
            }
        }
    }
}
