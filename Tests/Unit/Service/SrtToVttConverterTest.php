<?php

declare(strict_types=1);

namespace Mpc\MpcVidply\Tests\Unit\Service;

use Mpc\MpcVidply\Service\SrtToVttConverter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SrtToVttConverter::class)]
final class SrtToVttConverterTest extends TestCase
{
    private SrtToVttConverter $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new SrtToVttConverter();
    }

    #[Test]
    public function emptyInputFails(): void
    {
        $result = $this->subject->convert('');

        self::assertFalse($result->success);
        self::assertSame('', $result->vtt);
        self::assertNotSame('', $result->errorMessage);
    }

    #[Test]
    public function whitespaceOnlyInputFails(): void
    {
        $result = $this->subject->convert("   \n\n  \r\n");

        self::assertFalse($result->success);
    }

    #[Test]
    public function inputWithoutValidCuesFails(): void
    {
        $result = $this->subject->convert("1\njust some text\nno timestamps here\n");

        self::assertFalse($result->success);
    }

    #[Test]
    public function convertsSimpleCueAndStartsWithWebVttHeader(): void
    {
        $srt = "1\n00:00:01,000 --> 00:00:04,000\nHello world\n";

        $result = $this->subject->convert($srt);

        self::assertTrue($result->success);
        self::assertStringStartsWith("WEBVTT\n", $result->vtt);
        self::assertStringContainsString('00:00:01.000 --> 00:00:04.000', $result->vtt);
        self::assertStringContainsString('Hello world', $result->vtt);
    }

    #[Test]
    public function convertsCommaDecimalSeparatorToDot(): void
    {
        $srt = "1\n00:01:02,500 --> 00:01:05,750\nText\n";

        $result = $this->subject->convert($srt);

        self::assertTrue($result->success);
        self::assertStringContainsString('00:01:02.500 --> 00:01:05.750', $result->vtt);
    }

    #[Test]
    public function padsMissingHourComponent(): void
    {
        $srt = "1\n01:02,500 --> 01:05,750\nText\n";

        $result = $this->subject->convert($srt);

        self::assertTrue($result->success);
        self::assertStringContainsString('00:01:02.500 --> 00:01:05.750', $result->vtt);
    }

    #[Test]
    public function stripsUtf8ByteOrderMark(): void
    {
        $srt = "\xEF\xBB\xBF1\n00:00:01,000 --> 00:00:02,000\nWith BOM\n";

        $result = $this->subject->convert($srt);

        self::assertTrue($result->success);
        self::assertStringStartsWith("WEBVTT\n", $result->vtt);
        self::assertStringContainsString('With BOM', $result->vtt);
    }

    #[Test]
    public function stripsAssStylingDirectivesButKeepsText(): void
    {
        $srt = "1\n00:00:01,000 --> 00:00:02,000\n{\\an8}Positioned text\n";

        $result = $this->subject->convert($srt);

        self::assertTrue($result->success);
        self::assertStringContainsString('Positioned text', $result->vtt);
        self::assertStringNotContainsString('{\\an8}', $result->vtt);
    }

    #[Test]
    public function stripsLegacyFontTagsButKeepsInnerText(): void
    {
        $srt = "1\n00:00:01,000 --> 00:00:02,000\n<font color=\"#fff\">Colored</font>\n";

        $result = $this->subject->convert($srt);

        self::assertTrue($result->success);
        self::assertStringContainsString('Colored', $result->vtt);
        self::assertStringNotContainsString('<font', $result->vtt);
        self::assertStringNotContainsString('</font>', $result->vtt);
    }

    #[Test]
    public function convertsMultipleCues(): void
    {
        $srt = "1\n00:00:01,000 --> 00:00:02,000\nFirst\n\n"
            . "2\n00:00:03,000 --> 00:00:04,000\nSecond\n";

        $result = $this->subject->convert($srt);

        self::assertTrue($result->success);
        self::assertStringContainsString('First', $result->vtt);
        self::assertStringContainsString('Second', $result->vtt);
        self::assertStringEndsWith("\n", $result->vtt);
    }

    #[Test]
    public function keepsMultiLineCueText(): void
    {
        $srt = "1\n00:00:01,000 --> 00:00:04,000\nFirst line\nSecond line\n";

        $result = $this->subject->convert($srt);

        self::assertTrue($result->success);
        self::assertStringContainsString("First line\nSecond line", $result->vtt);
    }

    #[Test]
    public function parsesCrlfBlockSeparators(): void
    {
        $srt = "1\r\n00:00:01,000 --> 00:00:02,000\r\nFirst\r\n\r\n"
            . "2\r\n00:00:03,000 --> 00:00:04,000\r\nSecond\r\n";

        $result = $this->subject->convert($srt);

        self::assertTrue($result->success);
        self::assertStringContainsString('00:00:01.000 --> 00:00:02.000', $result->vtt);
        self::assertStringContainsString('First', $result->vtt);
        self::assertStringContainsString('Second', $result->vtt);
    }

    #[Test]
    public function convertsLatin1EncodedInputToUtf8(): void
    {
        // "Grüße" encoded as ISO-8859-1 (ü = 0xFC, ß = 0xDF).
        $latin1Text = "Gr\xFC\xDFe";
        $srt = "1\n00:00:01,000 --> 00:00:02,000\n" . $latin1Text . "\n";

        $result = $this->subject->convert($srt);

        self::assertTrue($result->success);
        self::assertTrue(mb_check_encoding($result->vtt, 'UTF-8'));
        self::assertStringContainsString('Grüße', $result->vtt);
    }

    #[Test]
    public function separatesCuesByBlankLinesWithSpaces(): void
    {
        $srt = "1\n00:00:01,000 --> 00:00:02,000\nFirst\n \t\n"
            . "2\n00:00:03,000 --> 00:00:04,000\nSecond\n  \n00:00:05,000 --> 00:00:06,000\nThird\n";

        $result = $this->subject->convert($srt);

        self::assertSame(
            "WEBVTT\n\n00:00:01.000 --> 00:00:02.000\nFirst\n\n"
            . "00:00:03.000 --> 00:00:04.000\nSecond\n\n00:00:05.000 --> 00:00:06.000\nThird\n",
            $result->vtt
        );
    }

    #[Test]
    public function keepsCueTextAfterALineWithSpaces(): void
    {
        $result = $this->subject->convert("1\n00:00:01,000 --> 00:00:02,000\nFirst line\n \nSecond line\n");

        self::assertStringContainsString('First line', $result->vtt);
        self::assertStringContainsString('Second line', $result->vtt);
    }

    #[Test]
    public function readsWindows1252Punctuation(): void
    {
        // Typographic quotes, dash and euro sign only exist in Windows-1252.
        $result = $this->subject->convert("1\n00:00:01,000 --> 00:00:02,000\n\x84F\xFCnf\x93 \x96 5 \x80\n");

        self::assertStringContainsString('„Fünf“ – 5 €', $result->vtt);
    }
}
