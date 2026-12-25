<?php

/**
 * This file is part of the package T3Planet/rte-ckeditor-pack.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace T3Planet\RteCkeditorPack\Tests\Unit\Utility;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use T3Planet\RteCkeditorPack\Utility\RteMarkupTransformationUtility;
use TYPO3\TestingFramework\Core\BaseTestCase;

final class RteMarkupTransformationUtilityTest extends BaseTestCase
{
    #[Test]
    #[DataProvider('collaborationMarkupProvider')]
    public function stripCollaborationMarkupRemovesMarkers(string $input, string $expected): void
    {
        self::assertSame(
            $expected,
            RteMarkupTransformationUtility::stripCollaborationMarkup($input)
        );
    }

    #[Test]
    #[DataProvider('restoreEscapedCollaborationMarkersProvider')]
    public function restoreEscapedCollaborationMarkersRestoresRealTags(string $input, string $expected): void
    {
        self::assertSame(
            $expected,
            RteMarkupTransformationUtility::restoreEscapedCollaborationMarkers($input)
        );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function collaborationMarkupProvider(): array
    {
        return [
            'raw comment markers' => [
                'this <comment-start name="eb44985ac1ebd511323130b78af83e819:ce4fe"></comment-start>is'
                . '<comment-end name="eb44985ac1ebd511323130b78af83e819:ce4fe"></comment-end> testing '
                . '<comment-start name="ef0e583a4b76c29e031ccd5f69b2aec3b:64f69"></comment-start>content'
                . '<comment-end name="ef0e583a4b76c29e031ccd5f69b2aec3b:64f69"></comment-end>',
                'this is testing content',
            ],
            'preview-sanitizer encoded comment markers' => [
                'this &lt;comment-start name="eb44985ac1ebd511323130b78af83e819:ce4fe"&gt;&lt;/comment-start&gt;is'
                . '&lt;comment-end name="eb44985ac1ebd511323130b78af83e819:ce4fe"&gt;&lt;/comment-end&gt; testing '
                . '&lt;comment-start name="ef0e583a4b76c29e031ccd5f69b2aec3b:64f69"&gt;&lt;/comment-start&gt;content'
                . '&lt;comment-end name="ef0e583a4b76c29e031ccd5f69b2aec3b:64f69"&gt;&lt;/comment-end&gt;',
                'this is testing content',
            ],
            'suggestion markers keep insertion text' => [
                'Hello <suggestion-start name="insertion:abc"></suggestion-start>world'
                . '<suggestion-end name="insertion:abc"></suggestion-end>!',
                'Hello world!',
            ],
        ];
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function restoreEscapedCollaborationMarkersProvider(): array
    {
        return [
            'entity-encoded comment markers' => [
                '<p>&lt;comment-start name="edd90745e80fe42e0fbf615f8123e2305:dcf38"&gt;&lt;/comment-start&gt;testing'
                . '&lt;comment-end name="edd90745e80fe42e0fbf615f8123e2305:dcf38"&gt;&lt;/comment-end&gt; is test</p>',
                '<p><comment-start name="edd90745e80fe42e0fbf615f8123e2305:dcf38"></comment-start>testing'
                . '<comment-end name="edd90745e80fe42e0fbf615f8123e2305:dcf38"></comment-end> is test</p>',
            ],
            'already real markers stay unchanged' => [
                '<p><comment-start name="abc:1"></comment-start>x<comment-end name="abc:1"></comment-end></p>',
                '<p><comment-start name="abc:1"></comment-start>x<comment-end name="abc:1"></comment-end></p>',
            ],
        ];
    }

    public function testTransformNeverDecodesEscapedEmbedsInsideHtmlAttributes(): void
    {
        $html = '<input type="text" value="&lt;iframe src=&quot;https://www.youtube.com/embed/qa&quot; style=&quot;position:fixed;inset:0;z-index:99999&quot; onload=&quot;alert(1)&quot;&gt;&lt;/iframe&gt;">'
            . '<input type="text" value="&lt;oembed url=&quot;https://www.youtube.com/watch?v=abc&quot;&gt;&lt;/oembed&gt;">';

        self::assertSame($html, RteMarkupTransformationUtility::transform($html));
    }

    public function testTransformEmbedsAllowsKnownHostsAndStripsStyleAndEvents(): void
    {
        $yt = RteMarkupTransformationUtility::transformEmbeds(
            '<p><iframe src="https://www.youtube.com/embed/abc" width="560" height="315" style="position:fixed;inset:0;z-index:99999" onload="alert(1)" allowfullscreen></iframe></p>'
        );
        self::assertStringContainsString('<iframe src="https://www.youtube.com/embed/abc"', $yt);
        self::assertStringContainsString('width="560"', $yt);
        self::assertStringContainsString('allowfullscreen', $yt);
        self::assertStringNotContainsString('style=', $yt);
        self::assertStringNotContainsString('onload', $yt);

        $escapedVimeo = RteMarkupTransformationUtility::transformEmbeds(
            '<p>&lt;iframe src=&quot;https://player.vimeo.com/video/12345&quot; style=&quot;position:fixed&quot;&gt;&lt;/iframe&gt;</p>'
        );
        self::assertStringContainsString('<iframe src="https://player.vimeo.com/video/12345"', $escapedVimeo);
        self::assertStringNotContainsString('style=', $escapedVimeo);

        $oembed = RteMarkupTransformationUtility::transformEmbeds(
            '<figure class="media"><oembed url="https://www.youtube.com/watch?v=abc"></oembed></figure>'
        );
        self::assertStringContainsString('class="media media-oembed-content"', $oembed);
        self::assertStringContainsString('src="https://www.youtube.com/embed/abc"', $oembed);
        self::assertStringContainsString(RteMarkupTransformationUtility::OEMBED_IFRAME_STYLE, $oembed);

        self::assertSame('<p></p>', RteMarkupTransformationUtility::transformEmbeds('<p><iframe src="https://evil.example/x"></iframe></p>'));
        self::assertSame('<p></p>', RteMarkupTransformationUtility::transformEmbeds('<p><iframe src="javascript:alert(1)"></iframe></p>'));
    }

    public function testStripCollaborationMarkupCanPreserveEscapedMarkers(): void
    {
        $input = '<p><comment-start name="a"></comment-start>hi<comment-end name="a"></comment-end> &lt;comment-start name="b"&gt;&lt;/comment-start&gt;</p>';
        self::assertSame(
            '<p>hi &lt;comment-start name="b"&gt;&lt;/comment-start&gt;</p>',
            RteMarkupTransformationUtility::stripCollaborationMarkup($input, false)
        );
    }

    public function testStripCollaborationMarkupRemovesEscapedDeletionWithPrecedingAttributes(): void
    {
        $escaped = 'a &lt;suggestion-start data-user=&quot;u1&quot; name=&quot;deletion:1:qa&quot;&gt;&lt;/suggestion-start&gt;DELETED'
            . '&lt;suggestion-end data-user=&quot;u1&quot; name=&quot;deletion:1:qa&quot;&gt;&lt;/suggestion-end&gt; b';
        self::assertSame('a  b', RteMarkupTransformationUtility::stripCollaborationMarkup($escaped));

        $singleQuoted = 'a &lt;suggestion-start name=&#039;deletion:1:qa&#039;&gt;DELETED&lt;suggestion-end name=&#039;deletion:1:qa&#039;&gt; b';
        self::assertSame('a  b', RteMarkupTransformationUtility::stripCollaborationMarkup($singleQuoted));

        $raw = 'a <suggestion-start data-user="u1" name="deletion:1:qa"></suggestion-start>DELETED'
            . '<suggestion-end data-user="u1" name="deletion:1:qa"></suggestion-end> b';
        self::assertSame('a  b', RteMarkupTransformationUtility::stripCollaborationMarkup($raw));
    }

    public function testStripCollaborationMarkupHandlesUppercaseAndMultiplePairs(): void
    {
        self::assertSame('one', RteMarkupTransformationUtility::stripCollaborationMarkup('&lt;COMMENT-START name=&quot;a&quot;&gt;one&lt;COMMENT-END name=&quot;a&quot;&gt;'));
        self::assertSame(
            'one mid two',
            RteMarkupTransformationUtility::stripCollaborationMarkup(
                '&lt;comment-start name=&quot;a&quot;&gt;one&lt;comment-end name=&quot;a&quot;&gt; mid &lt;comment-start name=&quot;b&quot;&gt;two&lt;comment-end name=&quot;b&quot;&gt;'
            )
        );
        self::assertSame(
            ' keep ',
            RteMarkupTransformationUtility::stripCollaborationMarkup(
                '&lt;suggestion-start name=&quot;deletion:1&quot;&gt;D1&lt;suggestion-end name=&quot;deletion:1&quot;&gt; keep '
                . '&lt;suggestion-start name=&quot;deletion:2&quot;&gt;D2&lt;suggestion-end name=&quot;deletion:2&quot;&gt;'
            )
        );
    }

    public function testStripCollaborationMarkupKeepsMarkersInsideAttributesCommentsAndRawText(): void
    {
        foreach ([
            '<span title="&lt;comment-start name=&quot;a&quot;&gt;">x</span>',
            '<span title="<comment-start name=a>">x</span>',
            '<!-- <comment-start name="a"></comment-start> -->x',
            '<textarea>&lt;comment-start name=&quot;a&quot;&gt;</textarea>',
        ] as $html) {
            self::assertSame($html, RteMarkupTransformationUtility::stripCollaborationMarkup($html));
        }
    }
}
