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
}
