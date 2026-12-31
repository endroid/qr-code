<?php

declare(strict_types=1);

namespace Endroid\QrCode\Tests;

use Endroid\QrCode\Color\Color;
use Endroid\QrCode\Logo\Logo;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\EpsWriter;
use Endroid\QrCode\Writer\PdfWriter;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\SvgWriter;
use Endroid\QrCode\Writer\WebPWriter;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class WriterRenderingTest extends TestCase
{
    public function testCompactSvgClosesAndRoundsHorizontalRuns(): void
    {
        $qrCode = new QrCode(
            data: 'QR Code',
            size: 301,
            margin: 11,
            roundBlockSizeMode: RoundBlockSizeMode::None,
            foregroundColor: new Color(23, 67, 109, 24)
        );

        $result = (new SvgWriter())->write($qrCode);
        $xml = new \SimpleXMLElement($result->getString());

        // The first finder-pattern run spans seven modules at fractional block size.
        $this->assertStringStartsWith('M11,11L111.33,11L111.33,25.33L11,25.33Z', (string) $xml->path['d']);
        $this->assertSame('#17436d', (string) $xml->path['fill']);
        $this->assertSame((string) $qrCode->getForegroundColor()->getOpacity(), (string) $xml->path['fill-opacity']);
    }

    #[TestWith([null, null, 3, 2])]
    #[TestWith([10, null, 10, 6])]
    #[TestWith([null, 5, 7, 5])]
    #[TestWith([10, 5, 10, 5])]
    public function testSvgRasterLogo(?int $width, ?int $height, int $expectedWidth, int $expectedHeight): void
    {
        $dataUri = 'data:image/gif;base64,R0lGODlhAwACAPAAAAAAAAAAACH5BAAAAAAALAAAAAADAAIAAAIChF8AOw==';
        $logo = new Logo($dataUri, $width, $height);
        $image = (new SvgWriter())->write(new QrCode('QR Code'), $logo)->getXml()->image;

        $this->assertSame($dataUri, (string) $image['href']);
        $this->assertSame((string) $expectedWidth, (string) $image['width']);
        $this->assertSame((string) $expectedHeight, (string) $image['height']);
    }

    #[TestWith(['data:image/gif,GIF89a'])]
    #[TestWith(['data:image/gif,GIF89a%00%00%00%00%00'])]
    public function testSvgRasterLogoRejectsInvalidDimensions(string $path): void
    {
        $this->expectExceptionMessage('Unable to parse image data at path');
        (new SvgWriter())->write(new QrCode('QR Code'), new Logo($path));
    }

    public function testEpsPreservesColorFormattingAndCoordinatePrecision(): void
    {
        $qrCode = new QrCode(
            data: 'QR Code',
            size: 301,
            margin: 11,
            roundBlockSizeMode: RoundBlockSizeMode::None,
            foregroundColor: new Color(23, 67, 109),
            backgroundColor: new Color(237, 241, 249)
        );

        $lines = explode("\n", (new EpsWriter())->write($qrCode)->getString());

        $this->assertSame('0.93 0.95 0.98 setrgbcolor', $lines[3]);
        $this->assertSame('0.09 0.26 0.43 setrgbcolor', $lines[5]);
        $this->assertSame('11.0000000000 11.0000000000 14.3333333333 14.3333333333 F', $lines[6]);
    }

    public function testNullWriterOptionsRetainDefaults(): void
    {
        $qrCode = new QrCode('QR Code');
        $cases = [
            [new PngWriter(), ['compression_level' => null]],
            [new WebPWriter(), ['quality' => null]],
            [new SvgWriter(), ['compact' => null, 'block_id' => null, 'exclude_xml_declaration' => null, 'exclude_svg_width_and_height' => null]],
        ];

        foreach ($cases as [$writer, $options]) {
            $this->assertSame($writer->write($qrCode)->getString(), $writer->write($qrCode, options: $options)->getString());
        }
    }

    public function testExplicitNullPngPaletteOptionKeepsTrueColor(): void
    {
        $writer = new PngWriter();
        $qrCode = new QrCode('QR Code');
        $palette = imagecreatefromstring($writer->write($qrCode)->getString());
        $trueColor = imagecreatefromstring($writer->write($qrCode, options: ['number_of_colors' => null])->getString());

        $this->assertFalse(imageistruecolor($palette));
        $this->assertTrue(imageistruecolor($trueColor));
    }

    public function testPngPreservesLogoPunchoutOnOpaqueBackground(): void
    {
        $qrCode = new QrCode('QR Code', size: 200, margin: 0);
        $logo = new Logo(__DIR__.'/assets/bender.png', resizeToWidth: 40, punchoutBackground: true);
        $image = imagecreatefromstring((new PngWriter())->write($qrCode, $logo)->getString());

        // The centered logo starts at (80, 80) with a transparent corner.
        $this->assertSame(127, imagecolorsforindex($image, imagecolorat($image, 80, 80))['alpha']);
        $this->assertSame(0, imagecolorsforindex($image, imagecolorat($image, 79, 80))['alpha']);
    }

    public function testPdfUsesExistingDocumentWithoutAddingPage(): void
    {
        $pdf = new \FPDF();
        $pdf->AddPage();
        $pdf->SetXY(5, 5);
        $pdf->SetFont('Helvetica', '', 12);
        $pdf->Cell(20, 5, 'Existing content');

        $result = (new PdfWriter())->write(new QrCode('QR Code'), options: [
            'fpdf' => $pdf,
            'unit' => null,
            'x' => 7,
            'y' => 11,
            'link' => 'https://example.com',
        ]);

        $this->assertSame($pdf, $result->getPdf());
        $this->assertSame(1, $pdf->PageNo());
        $this->assertStringContainsString('/URI (https://example.com)', $result->getString());
    }

    public function testPdfLinkAreaMatchesQrCodeSizeAtOffset(): void
    {
        $pdf = new class extends \FPDF {
            /** @var array<int|float|string> */
            public array $linkArgs = [];

            public function Link($x, $y, $w, $h, $link): void
            {
                $this->linkArgs = [$x, $y, $w, $h, $link];
                parent::Link($x, $y, $w, $h, $link);
            }
        };
        $pdf->AddPage();

        (new PdfWriter())->write(new QrCode('QR Code'), options: [
            'fpdf' => $pdf,
            'x' => 7,
            'y' => 11,
            'link' => 'https://example.com',
        ]);

        // FPDF::Link() takes width and height, not the bottom-right corner.
        $this->assertSame([7, 11, 320, 320, 'https://example.com'], $pdf->linkArgs);
    }
}
