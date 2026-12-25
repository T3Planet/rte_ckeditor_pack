<?php

declare(strict_types=1);

namespace T3Planet\RteCkeditorPack\Tests\Unit\Utility;

use PHPUnit\Framework\TestCase;
use T3Planet\RteCkeditorPack\Utility\MathMlFrontendRenderer;

final class MathMlFrontendRendererTest extends TestCase
{
    public function testPrepareForBackendPreviewReplacesMathMlWithWirisImage(): void
    {
        $html = '<p>Math</p><math xmlns="http://www.w3.org/1998/Math/MathML">'
            . '<semantics><mrow><mi>x</mi></mrow>'
            . '<annotation encoding="application/vnd.wiris.mtweb-params+json">'
            . '{"language":"en","wiriseditorsavemode":"image"}</annotation>'
            . '</semantics></math>';

        $result = (new MathMlFrontendRenderer())->prepareForBackendPreview($html);

        self::assertStringContainsString('<p>Math</p>', $result);
        self::assertStringContainsString('rte-ckeditor-pack-formula--math', $result);
        self::assertStringContainsString('<img class="Wirisformula"', $result);
        self::assertStringContainsString('https://www.wiris.net/demo/editor/render.svg?', $result);
        self::assertStringNotContainsString('wiriseditorsavemode', $result);
        self::assertStringNotContainsString('<math', $result);
    }

    public function testPrepareForBackendPreviewReplacesSafeXmlMathMl(): void
    {
        $html = '<p>Chem</p>«math class=¨wrs_chemistry¨»«semantics»«mrow»'
            . '«mn»2«/mn»«msub»«mi»H«/mi»«mn»2«/mn»«/msub»'
            . '«/mrow»«annotation encoding=¨application/vnd.wiris.mtweb-params+json¨»'
            . '{"language":"en","wiriseditorsavemode":"image"}«/annotation»«/semantics»«/math»';

        $result = (new MathMlFrontendRenderer())->prepareForBackendPreview($html);

        self::assertStringContainsString('Wirisformula', $result);
        self::assertStringContainsString('rte-ckeditor-pack-formula--chem', $result);
        self::assertStringNotContainsString('wiriseditorsavemode', $result);
    }

    public function testPrepareForBackendPreviewReplacesEntityEncodedMathMl(): void
    {
        $html = '<p>Math</p>&lt;math&gt;&lt;semantics&gt;&lt;mrow&gt;&lt;mi&gt;x&lt;/mi&gt;&lt;/mrow&gt;'
            . '&lt;annotation encoding="application/vnd.wiris.mtweb-params+json"&gt;'
            . '{"language":"en","wiriseditorsavemode":"image"}&lt;/annotation&gt;&lt;/semantics&gt;&lt;/math&gt;';

        $result = (new MathMlFrontendRenderer())->prepareForBackendPreview($html);

        self::assertStringContainsString('Wirisformula', $result);
        self::assertStringNotContainsString('wiriseditorsavemode', $result);
    }

    public function testStripWirisEditorAnnotationsRemovesJsonPayload(): void
    {
        $mathml = '<math><semantics><mrow><mi>a</mi></mrow>'
            . '<annotation encoding="application/vnd.wiris.mtweb-params+json">'
            . '{"language":"en"}</annotation></semantics></math>';

        $result = (new MathMlFrontendRenderer())->stripWirisEditorAnnotations($mathml);

        self::assertStringNotContainsString('annotation', $result);
        self::assertStringNotContainsString('language', $result);
        self::assertStringContainsString('<mi>a</mi>', $result);
    }

    public function testProcessLeavesGuillemetDataMathmlAttributeIntact(): void
    {
        $html = '<p>Eq</p><img class="Wirisformula" data-mathml="«math xmlns=¨http://www.w3.org/1998/Math/MathML¨»«mi»x«/mi»«/math»" alt="x" />';

        $result = (new MathMlFrontendRenderer())->process($html);

        self::assertStringContainsString('data-mathml="«math xmlns=¨http://www.w3.org/1998/Math/MathML¨»«mi»x«/mi»«/math»"', $result);
        self::assertStringNotContainsString('xmlns="http://www.w3.org/1998/Math/MathML" display="inline"', $result);
        self::assertStringNotContainsString('data-mathml="<math', $result);
    }

    public function testProcessStillNormalizesBodyMathMl(): void
    {
        $html = '<p>Eq</p>«math»«mi»x«/mi»«/math»';

        $result = (new MathMlFrontendRenderer())->process($html);

        self::assertStringContainsString('<math xmlns="http://www.w3.org/1998/Math/MathML" display="inline">', $result);
        self::assertStringContainsString('<mi>x</mi>', $result);
        self::assertStringNotContainsString('«math', $result);
    }

    public function testEntityEncodedBranchStripsDisallowedElements(): void
    {
        $renderer = new MathMlFrontendRenderer();
        $cases = [
            '&lt;math&gt;&lt;span data-repro="b1"&gt;hello&lt;/span&gt;&lt;mi&gt;x&lt;/mi&gt;&lt;/math&gt;' => '<span',
            '&lt;math&gt;&lt;img src="x" alt="y" /&gt;&lt;mi&gt;x&lt;/mi&gt;&lt;/math&gt;' => '<img',
            '&lt;math&gt;&lt;script&gt;noop()&lt;/script&gt;&lt;mi&gt;x&lt;/mi&gt;&lt;/math&gt;' => '<script',
            '&lt;math&gt;&lt;svg&gt;&lt;foreignObject&gt;&lt;div&gt;x&lt;/div&gt;&lt;/foreignObject&gt;&lt;/svg&gt;&lt;mi&gt;x&lt;/mi&gt;&lt;/math&gt;' => '<svg',
            '&lt;math&gt;&lt;iframe src="https://example.invalid"&gt;&lt;/iframe&gt;&lt;mi&gt;x&lt;/mi&gt;&lt;/math&gt;' => '<iframe',
            '&lt;math&gt;&lt;a href="https://example.invalid"&gt;link&lt;/a&gt;&lt;mi&gt;x&lt;/mi&gt;&lt;/math&gt;' => '<a',
            '&lt;math&gt;&lt;style&gt;body{}&lt;/style&gt;&lt;mi&gt;x&lt;/mi&gt;&lt;/math&gt;' => '<style',
            '&lt;math&gt;&lt;semantics&gt;&lt;mi&gt;x&lt;/mi&gt;&lt;annotation-xml encoding="text/html"&gt;&lt;span&gt;h&lt;/span&gt;&lt;/annotation-xml&gt;&lt;/semantics&gt;&lt;/math&gt;' => 'annotation-xml',
        ];

        foreach ($cases as $input => $forbidden) {
            $result = $renderer->process($input);
            self::assertStringNotContainsString($forbidden, strtolower($result), 'Forbidden markup leaked for: ' . $input);
            self::assertStringContainsString('<mi>x</mi>', $result);
        }
    }

    public function testGuillemetBranchStripsDisallowedElements(): void
    {
        $renderer = new MathMlFrontendRenderer();
        $cases = [
            '«math»«span data-repro=¨b2¨»hello«/span»«mi»x«/mi»«/math»' => '<span',
            '«math»«img src=¨x¨ alt=¨y¨ /»«mi»x«/mi»«/math»' => '<img',
            '«math»«script»noop()«/script»«mi»x«/mi»«/math»' => '<script',
            '«math»«svg»«foreignObject»«div»x«/div»«/foreignObject»«/svg»«mi»x«/mi»«/math»' => '<svg',
            '«math»«iframe src=¨https://example.invalid¨»«/iframe»«mi»x«/mi»«/math»' => '<iframe',
            '«math»«a href=¨https://example.invalid¨»link«/a»«mi»x«/mi»«/math»' => '<a',
            '«math»«style»body{}«/style»«mi»x«/mi»«/math»' => '<style',
            '«math»«semantics»«mi»x«/mi»«annotation-xml encoding=¨text/html¨»«span»h«/span»«/annotation-xml»«/semantics»«/math»' => 'annotation-xml',
        ];

        foreach ($cases as $input => $forbidden) {
            $result = $renderer->process($input);
            self::assertStringNotContainsString($forbidden, strtolower($result), 'Forbidden markup leaked for: ' . $input);
            self::assertStringContainsString('<mi>x</mi>', $result);
        }
    }

    public function testRawMathBranchStripsDisallowedElements(): void
    {
        $renderer = new MathMlFrontendRenderer();
        $input = '<p>Text</p><math><span data-repro="raw">bad</span><img src="x" alt="y" /><annotation-xml encoding="text/html"><p>h</p></annotation-xml><mi>x</mi></math>';
        $result = $renderer->process($input);

        self::assertStringNotContainsString('<span', $result);
        self::assertStringNotContainsString('<img', $result);
        self::assertStringNotContainsString('annotation-xml', $result);
        self::assertStringContainsString('<mi>x</mi>', $result);
    }

    public function testDisallowedAttributesStrippedAcrossAllBranches(): void
    {
        $renderer = new MathMlFrontendRenderer();
        $inputs = [
            '&lt;math onclick="noop" style="color:red" href="javascript:noop" data-test="x"&gt;&lt;mi onerror="noop" src="data:text/plain,x"&gt;x&lt;/mi&gt;&lt;/math&gt;',
            '«math onclick=¨noop¨ style=¨color:red¨ href=¨javascript:noop¨ data-test=¨x¨»«mi onerror=`noop` src=`data:text/plain,x`»x«/mi»«/math»',
            '<math onclick="noop" style="color:red" href="javascript:noop" data-test="x"><mi onerror="noop" src="data:text/plain,x" alttext="javascript:noop">x</mi></math>',
        ];

        foreach ($inputs as $input) {
            $result = $renderer->process($input);
            self::assertStringNotContainsString('onclick', $result);
            self::assertStringNotContainsString('onerror', $result);
            self::assertStringNotContainsString('style=', $result);
            self::assertStringNotContainsString('href=', $result);
            self::assertStringNotContainsString('src=', $result);
            self::assertStringNotContainsString('data-test', $result);
            self::assertStringNotContainsString('javascript:', strtolower($result));
            self::assertStringNotContainsString('data:text', strtolower($result));
            self::assertStringContainsString('<mi>x</mi>', $result);
        }
    }

    public function testDoctypeAndEntityDeclarationsFailClosed(): void
    {
        $renderer = new MathMlFrontendRenderer();
        $doctype = '&lt;math&gt;&lt;!DOCTYPE math [&lt;!ENTITY x "y"&gt;]&gt;&lt;mi&gt;x&lt;/mi&gt;&lt;/math&gt;';
        $result = $renderer->process($doctype);

        self::assertStringNotContainsString('<math', $result);
        self::assertStringContainsString('&lt;math&gt;', $result);
    }

    public function testMalformedXmlFailsClosedInBothBranches(): void
    {
        $renderer = new MathMlFrontendRenderer();

        $malformedB1 = '&lt;math&gt;&lt;span data-repro=b1&gt;hello&lt;/span&gt;&lt;/math&gt;';
        $resB1 = $renderer->process($malformedB1);
        self::assertStringNotContainsString('<math', $resB1);
        self::assertStringNotContainsString('<span', $resB1);
        self::assertStringContainsString('&lt;math&gt;', $resB1);

        $malformedB2 = '«math»«span data-repro=b2»hello«/span»«/math»';
        $resB2 = $renderer->process($malformedB2);
        self::assertStringNotContainsString('<math', $resB2);
        self::assertStringNotContainsString('<span', $resB2);
        self::assertStringContainsString('&lt;math&gt;', $resB2);
    }

    public function testProtectedContextsStayUntouched(): void
    {
        $renderer = new MathMlFrontendRenderer();

        $cases = [
            '<textarea>&lt;math&gt;&lt;mi&gt;x&lt;/mi&gt;&lt;/math&gt;</textarea>',
            '<script>const s = "«math»«mi»x«/mi»«/math»";<\/script>',
            '<style>/* «math»«mi»x«/mi»«/math» */</style>',
            '<title>&lt;math&gt;&lt;mi&gt;x&lt;/mi&gt;&lt;/math&gt;</title>',
            '<!-- «math»«mi»x«/mi»«/math» -->',
            '<div data-expr="a > b" data-mathml="«math»«mi»x«/mi»«/math»">ok</div>',
        ];

        foreach ($cases as $input) {
            self::assertSame($input, $renderer->process($input), 'Protected context was modified: ' . $input);
        }
    }

    public function testBackendPreviewSanitizesDisallowedMarkupBeforeWirisUrl(): void
    {
        $renderer = new MathMlFrontendRenderer();
        $html = '<p>Preview</p>&lt;math onclick="noop"&gt;&lt;span data-repro="b1"&gt;bad&lt;/span&gt;&lt;mi&gt;x&lt;/mi&gt;&lt;/math&gt;';
        $result = $renderer->prepareForBackendPreview($html);

        self::assertStringContainsString('Wirisformula', $result);
        self::assertStringNotContainsString('onclick', $result);
        self::assertStringNotContainsString('data-repro', $result);
        self::assertStringNotContainsString('bad', $result);
        self::assertStringContainsString('mml=%3Cmath%3E%3Cmi%3Ex%3C%2Fmi%3E%3C%2Fmath%3E', $result);
    }

    public function testProcessIsMarkedAsAllowedCallableForTypo3UserFunc(): void
    {
        $method = new \ReflectionMethod(MathMlFrontendRenderer::class, 'process');
        $names = array_map(static fn (\ReflectionAttribute $a): string => $a->getName(), $method->getAttributes());
        self::assertContains('TYPO3\\CMS\\Core\\Attribute\\AsAllowedCallable', $names);
    }

    public function testProcessIsIdempotentAndKeepsSanitizedOutput(): void
    {
        $renderer = new MathMlFrontendRenderer();
        $inputs = [
            '<math><mfrac><mi>a</mi><mi>b</mi></mfrac></math>',
            '&lt;math&gt;&lt;msup&gt;&lt;mi mathvariant="bold"&gt;x&lt;/mi&gt;&lt;mn&gt;2&lt;/mn&gt;&lt;/msup&gt;&lt;/math&gt;',
            '«math class=¨wrs_chemistry¨»«msub»«mi»H«/mi»«mn»2«/mn»«/msub»«mi»O«/mi»«/math»',
            '<math><span data-repro="twice">bad</span><mi>x</mi></math>',
        ];
        foreach ($inputs as $input) {
            $once = $renderer->process($input);
            $twice = $renderer->process($once);
            self::assertSame($twice, $renderer->process($twice), 'Repeated processing changed output for: ' . $input);
            self::assertSame(self::canonicalAttributes($once), self::canonicalAttributes($twice), 'Second pass changed output for: ' . $input);
            self::assertStringNotContainsString('data-repro', $once);
        }
    }

    public function testPrefixedMathMlIsNormalizedWithoutPrefixedChildren(): void
    {
        $renderer = new MathMlFrontendRenderer();
        $result = $renderer->process('<m:math xmlns:m="http://www.w3.org/1998/Math/MathML"><svg:script xmlns:svg="http://www.w3.org/2000/svg">x</svg:script><m:mi>z</m:mi></m:math>');
        self::assertStringNotContainsString('script', strtolower($result));
        self::assertStringNotContainsString('<m:', $result);
        self::assertStringContainsString('<mi>z</mi>', $result);

        $foreign = $renderer->sanitizeMathMlFragment('<math xmlns="http://www.w3.org/2000/svg"><mi>x</mi></math>');
        self::assertStringNotContainsString('<math', $foreign);
    }

    public function testUppercaseProtectedContextsStayUntouched(): void
    {
        $renderer = new MathMlFrontendRenderer();
        $cases = [
            '<TEXTAREA>&lt;math&gt;&lt;mi&gt;x&lt;/mi&gt;&lt;/math&gt;</TEXTAREA>',
            '<SCRIPT>var s = \'«math»«mi»x«/mi»«/math»\';<\/SCRIPT>',
            '<img class="Wirisformula" DATA-MATHML="&lt;math&gt;&lt;mi&gt;x&lt;/mi&gt;&lt;/math&gt;" alt="x" />',
            "<div title='a > b' data-mathml='«math»«mi»x«/mi»«/math»'>t</div>",
            '<!-- <math><mi>x</mi></math> -->',
        ];
        foreach ($cases as $input) {
            self::assertSame($input, $renderer->process($input), 'Protected context was modified: ' . $input);
        }
    }


    public function testHtmlNamedEntitiesInMathMlAreNormalizedSafely(): void
    {
        $renderer = new MathMlFrontendRenderer();

        $nbsp = $renderer->process('<p><math><mn>5</mn><mo>&nbsp;</mo><mi>kg</mi></math></p>');
        self::assertStringContainsString('<math xmlns="http://www.w3.org/1998/Math/MathML" display="inline">', $nbsp);
        self::assertStringContainsString("<mn>5</mn><mo>\u{00A0}</mo><mi>kg</mi>", $nbsp);
        self::assertStringNotContainsString('&lt;math&gt;', $nbsp);

        $mathEntities = $renderer->process('<math><mi>&alpha;</mi><mo>&times;</mo><mi>&pi;</mi><mo>&le;</mo><mi>&infin;</mi><mo>&minus;</mo><mn>1</mn><mo>&ge;</mo><mn>0</mn><mo>&ne;</mo><mn>2</mn><mo>&plusmn;</mo><mn>3</mn><mo>&divide;</mo><mn>4</mn></math>');
        self::assertStringContainsString('<mi>α</mi>', $mathEntities);
        self::assertStringContainsString('<mo>×</mo>', $mathEntities);
        self::assertStringContainsString('<mi>π</mi>', $mathEntities);
        self::assertStringContainsString('<mo>≤</mo>', $mathEntities);
        self::assertStringContainsString('<mi>∞</mi>', $mathEntities);
        self::assertStringContainsString('<mo>−</mo>', $mathEntities);
        self::assertStringContainsString('<mo>≥</mo>', $mathEntities);
        self::assertStringContainsString('<mo>≠</mo>', $mathEntities);
        self::assertStringContainsString('<mo>±</mo>', $mathEntities);
        self::assertStringContainsString('<mo>÷</mo>', $mathEntities);

        $numericRefs = $renderer->process('<math><mn>5</mn><mo>&#160;</mo><mo>&#x00A0;</mo><mo>&#60;</mo><mn>9</mn></math>');
        self::assertStringContainsString("<mo>\u{00A0}</mo><mo>\u{00A0}</mo><mo>&lt;</mo>", $numericRefs);

        $safeXml = $renderer->process('«math»«mn»5«/mn»«mo»§nbsp;«/mo»«mi»kg«/mi»«/math»');
        self::assertStringContainsString("<mn>5</mn><mo>\u{00A0}</mo><mi>kg</mi>", $safeXml);
    }

    public function testLessThanAndAmpersandOperatorsRenderInRawAndEscapedBranches(): void
    {
        $renderer = new MathMlFrontendRenderer();

        // Raw Branch 3
        $rawLt = $renderer->process('<p><math><mi>x</mi><mo>&lt;</mo><mn>5</mn></math></p>');
        self::assertStringContainsString('<mi>x</mi><mo>&lt;</mo><mn>5</mn>', $rawLt);
        self::assertStringContainsString('<math xmlns="http://www.w3.org/1998/Math/MathML" display="inline">', $rawLt);

        $rawAmp = $renderer->process('<p><math><mi>a</mi><mo>&amp;</mo><mi>b</mi></math></p>');
        self::assertStringContainsString('<mi>a</mi><mo>&amp;</mo><mi>b</mi>', $rawAmp);
        self::assertStringContainsString('<math xmlns="http://www.w3.org/1998/Math/MathML" display="inline">', $rawAmp);

        // Escaped Branch 1 (double-escaped inner operators)
        $doubleEscapedLt = $renderer->process('<p>&lt;math&gt;&lt;mi&gt;x&lt;/mi&gt;&lt;mo&gt;&amp;lt;&lt;/mo&gt;&lt;mn&gt;5&lt;/mn&gt;&lt;/math&gt;</p>');
        self::assertStringContainsString('<mi>x</mi><mo>&lt;</mo><mn>5</mn>', $doubleEscapedLt);

        // Escaped Branch 1 (single-escaped inner operators from TYPO3 v12 htmlSpecialChars=2)
        $singleEscapedLt = $renderer->process('<p>&lt;math&gt;&lt;mi&gt;x&lt;/mi&gt;&lt;mo&gt;&lt;&lt;/mo&gt;&lt;mn&gt;5&lt;/mn&gt;&lt;/math&gt;</p>');
        self::assertStringContainsString('<math xmlns="http://www.w3.org/1998/Math/MathML" display="inline"><mi>x</mi><mo>&lt;</mo><mn>5</mn></math>', $singleEscapedLt);

        $singleEscapedAmp = $renderer->process('<p>&lt;math&gt;&lt;mi&gt;a&lt;/mi&gt;&lt;mo&gt;&amp;&lt;/mo&gt;&lt;mi&gt;b&lt;/mi&gt;&lt;/math&gt;</p>');
        self::assertStringContainsString('<math xmlns="http://www.w3.org/1998/Math/MathML" display="inline"><mi>a</mi><mo>&amp;</mo><mi>b</mi></math>', $singleEscapedAmp);

        $singleEscapedWithAttrs = $renderer->process('<p>&lt;math class=&quot;wrs_chemistry&quot;&gt;&lt;mi&gt;x&lt;/mi&gt;&lt;mo&gt;&lt;&lt;/mo&gt;&lt;mo&gt;&nbsp;&lt;/mo&gt;&lt;mn&gt;5&lt;/mn&gt;&lt;/math&gt;</p>');
        self::assertStringContainsString('class="wrs_chemistry"', $singleEscapedWithAttrs);
        self::assertStringContainsString("<mi>x</mi><mo>&lt;</mo><mo>\u{00A0}</mo><mn>5</mn>", $singleEscapedWithAttrs);
    }

    public function testEntityNormalizationBlocksXmlAndHtmlInjectionBypasses(): void
    {
        $renderer = new MathMlFrontendRenderer();

        // Uppercase HTML5 aliases &LT;, &GT;, &AMP;, &QUOT; must stay inert text, never markup
        $upperAlias = $renderer->process('<math><mtext>&LT;img src=x onerror=alert(1)&GT;</mtext></math>');
        self::assertStringNotContainsString('<img', strtolower($upperAlias));
        self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $upperAlias);

        $doubleEncodedScript = $renderer->process('<math><mtext>&AMP;lt;script&AMP;gt;alert(1)&AMP;lt;/script&AMP;gt;</mtext></math>');
        self::assertStringNotContainsString('<script', strtolower($doubleEncodedScript));
        self::assertStringContainsString('&amp;lt;script&amp;gt;', $doubleEncodedScript);

        $numericEncodedTag = $renderer->process('<math><mtext>&#60;img src=x onerror=alert(1)&#62;</mtext></math>');
        self::assertStringNotContainsString('<img', strtolower($numericEncodedTag));
        self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $numericEncodedTag);

        // Double-escaped &amp;nbsp; must not be double-decoded
        $doubleNbsp = $renderer->process('<math><mtext>&amp;nbsp;</mtext></math>');
        self::assertStringContainsString('&amp;nbsp;', $doubleNbsp);

        // Unknown named entity must fail closed
        $unknownEntity = $renderer->process('<math><mi>&notanhtmlentity;</mi></math>');
        self::assertStringNotContainsString('<math', $unknownEntity);
        self::assertStringContainsString('&lt;math&gt;', $unknownEntity);

        // Malformed escaped XSS payload must still fail closed even with tag-only fallback
        $malformedXss = $renderer->process('&lt;math&gt;&lt;img src=x onerror=alert(1)&gt;&lt;/math&gt;');
        self::assertStringNotContainsString('<math', $malformedXss);
        self::assertStringNotContainsString('<img', strtolower($malformedXss));
    }

    public function testMathMlInsideListsAndTablesIsNormalized(): void
    {
        $renderer = new MathMlFrontendRenderer();

        $ul = $renderer->process('<ul><li>Item <math><mi>x</mi><mo>+</mo><mn>1</mn></math></li></ul>');
        self::assertStringContainsString('<ul><li>Item <math xmlns="http://www.w3.org/1998/Math/MathML" display="inline"><mi>x</mi><mo>+</mo><mn>1</mn></math></li></ul>', $ul);

        $ol = $renderer->process('<ol><li>Item <math><mn>5</mn><mo>&nbsp;</mo><mi>kg</mi></math></li></ol>');
        self::assertStringContainsString("<ol><li>Item <math xmlns=\"http://www.w3.org/1998/Math/MathML\" display=\"inline\"><mn>5</mn><mo>\u{00A0}</mo><mi>kg</mi></math></li></ol>", $ol);

        $table = $renderer->process('<table><tbody><tr><td><math><mi>y</mi><mo>&lt;</mo><mn>2</mn></math></td></tr></tbody></table>');
        self::assertStringContainsString('<table><tbody><tr><td><math xmlns="http://www.w3.org/1998/Math/MathML" display="inline"><mi>y</mi><mo>&lt;</mo><mn>2</mn></math></td></tr></tbody></table>', $table);
    }

    /** Sort attributes of each tag so attribute order does not affect comparison. */
    private static function canonicalAttributes(string $html): string
    {
        return preg_replace_callback('/<([a-z]+)((?:\s+[a-z:-]+="[^"]*")+)(\s*)>/i', static function (array $m): string {
            preg_match_all('/\s+[a-z:-]+="[^"]*"/i', $m[2], $attrs);
            $list = $attrs[0];
            sort($list);
            return '<' . $m[1] . implode('', $list) . '>';
        }, $html) ?? $html;
    }

    public function testProcessAndSanitizerAllowSafeRteEmbedsAndBlockUnsafeIframes(): void
    {
        $renderer = new MathMlFrontendRenderer();
        $sanitizer = $renderer->build();

        $yt = $sanitizer->sanitize($renderer->process(
            '<p><iframe src="https://www.youtube.com/embed/abc" width="560" height="315" style="position:fixed;inset:0;z-index:99999" onload="alert(1)" allowfullscreen></iframe></p>'
        ));
        self::assertStringContainsString('<iframe', $yt);
        self::assertStringContainsString('src="https://www.youtube.com/embed/abc"', $yt);
        self::assertStringNotContainsString('position:fixed', $yt);
        self::assertStringNotContainsString('z-index', $yt);
        self::assertStringNotContainsString('onload', $yt);

        $oembed = $sanitizer->sanitize($renderer->process(
            '<figure class="media"><oembed url="https://www.youtube.com/watch?v=abc"></oembed></figure>'
        ));
        self::assertStringContainsString('class="media media-oembed-content"', $oembed);
        self::assertStringContainsString('src="https://www.youtube.com/embed/abc"', $oembed);

        // Even if called directly on sanitizer without process(), evil hosts, javascript:, and arbitrary style are blocked.
        $evilDirect = $sanitizer->sanitize('<p><iframe src="https://evil.example/x"></iframe><iframe src="javascript:alert(1)"></iframe></p>');
        self::assertStringNotContainsString('<iframe', $evilDirect);

        $styleDirect = $sanitizer->sanitize('<p><iframe src="https://www.youtube.com/embed/abc" style="position:fixed;inset:0;z-index:99999" onload="alert(1)"></iframe></p>');
        self::assertStringContainsString('<iframe', $styleDirect);
        self::assertStringNotContainsString('position:fixed', $styleDirect);
        self::assertStringNotContainsString('onload', $styleDirect);
    }

    public function testProcessStripsCollaborationMarkersWithoutMathOrEmbeds(): void
    {
        $renderer = new MathMlFrontendRenderer();
        self::assertSame(
            'Before highlighted text after.',
            $renderer->process('Before <comment-start name="qa-thread-1:qa"></comment-start>highlighted text<comment-end name="qa-thread-1:qa"></comment-end> after.')
        );
        self::assertSame(
            'Before highlighted text after.',
            $renderer->process('Before &lt;comment-start name=&quot;qa-thread-1:qa&quot;&gt;&lt;/comment-start&gt;highlighted text&lt;comment-end name=&quot;qa-thread-1:qa&quot;&gt;&lt;/comment-end&gt; after.')
        );
        self::assertSame(
            'added',
            $renderer->process('&lt;suggestion-start name=&quot;insertion:1&quot;&gt;added&lt;suggestion-end name=&quot;insertion:1&quot;&gt;')
        );
    }

    public function testProcessRemovesDeletionSuggestionsIncludingDeletedContent(): void
    {
        $renderer = new MathMlFrontendRenderer();
        self::assertSame(
            'a  b',
            $renderer->process('a <suggestion-start name="deletion:1:qa"></suggestion-start>DELETED<suggestion-end name="deletion:1:qa"></suggestion-end> b')
        );
        self::assertSame(
            'a  b',
            $renderer->process('a &lt;suggestion-start data-user=&quot;u1&quot; name=&quot;deletion:1:qa&quot;&gt;&lt;/suggestion-start&gt;DELETED&lt;suggestion-end data-user=&quot;u1&quot; name=&quot;deletion:1:qa&quot;&gt;&lt;/suggestion-end&gt; b')
        );
        self::assertSame(
            '',
            $renderer->process('&lt;suggestion-start name=&quot;deletion:1&quot;&gt;<math><mi>x</mi></math><iframe src="https://www.youtube.com/embed/abc"></iframe>&lt;suggestion-end name=&quot;deletion:1&quot;&gt;')
        );
    }

    public function testProcessKeepsCollaborationMarkersOnlyInAuthenticatedVisualEditorEditMode(): void
    {
        $renderer = new MathMlFrontendRenderer();
        $html = 'Before <comment-start name="qa-thread-1:qa"></comment-start>highlighted text<comment-end name="qa-thread-1:qa"></comment-end> after.';
        $previousRequest = $GLOBALS['TYPO3_REQUEST'] ?? null;
        $previousBeUser = $GLOBALS['BE_USER'] ?? null;
        try {
            $GLOBALS['TYPO3_REQUEST'] = (new \TYPO3\CMS\Core\Http\ServerRequest())->withQueryParams(['editMode' => '1']);

            unset($GLOBALS['BE_USER']);
            self::assertSame('Before highlighted text after.', $renderer->process($html));

            $anonymous = $this->getMockBuilder(\TYPO3\CMS\Core\Authentication\BackendUserAuthentication::class)
                ->disableOriginalConstructor()
                ->getMock();
            $anonymous->user = ['uid' => 0];
            $GLOBALS['BE_USER'] = $anonymous;
            self::assertSame('Before highlighted text after.', $renderer->process($html));

            $beUser = $this->getMockBuilder(\TYPO3\CMS\Core\Authentication\BackendUserAuthentication::class)
                ->disableOriginalConstructor()
                ->getMock();
            $beUser->user = ['uid' => 1];
            $GLOBALS['BE_USER'] = $beUser;
            self::assertSame($html, $renderer->process($html));

            $GLOBALS['TYPO3_REQUEST'] = new \TYPO3\CMS\Core\Http\ServerRequest();
            self::assertSame('Before highlighted text after.', $renderer->process($html));
        } finally {
            if ($previousRequest === null) {
                unset($GLOBALS['TYPO3_REQUEST']);
            } else {
                $GLOBALS['TYPO3_REQUEST'] = $previousRequest;
            }
            if ($previousBeUser === null) {
                unset($GLOBALS['BE_USER']);
            } else {
                $GLOBALS['BE_USER'] = $previousBeUser;
            }
        }
    }
}
