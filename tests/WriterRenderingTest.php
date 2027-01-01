<?php

declare(strict_types=1);

namespace Endroid\QrCode\Tests;

use Endroid\QrCode\Color\Color;
use Endroid\QrCode\Label\Label;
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

    #[TestWith([60, 20, null, 10, 30, 10])]
    #[TestWith([20, 60, null, 90, 30, 90])]
    #[TestWith([107, 107, 124, null, 124, 124])]
    public function testPdfLogoKeepsAspectRatio(
        int $sourceWidth,
        int $sourceHeight,
        ?int $width,
        ?int $height,
        int $expectedWidth,
        int $expectedHeight,
    ): void {
        $path = sys_get_temp_dir().'/'.uniqid('logo-').'.png';
        imagepng(imagecreatetruecolor($sourceWidth, $sourceHeight), $path);

        $pdf = new \FPDF('P', 'pt');
        $pdf->SetCompression(false);
        $pdf->AddPage();

        try {
            $result = (new PdfWriter())->write(new QrCode('QR Code'), new Logo($path, $width, $height), options: [
                'fpdf' => $pdf,
            ]);
        } finally {
            unlink($path);
        }

        // FPDF draws an image as "q <width> 0 0 <height> <x> <y> cm /I1 Do Q", in points.
        $this->assertStringContainsString(
            sprintf('q %.2F 0 0 %.2F ', $expectedWidth, $expectedHeight),
            $result->getString(),
        );
    }

    public function testPdfKeepsLabelOnTheSamePageInPoints(): void
    {
        $result = (new PdfWriter())->write(new QrCode('QR Code'), label: new Label('Label'), options: [
            'unit' => 'pt',
        ]);

        // The label sits inside FPDF's default 2 cm bottom margin, which would start a new page.
        $this->assertSame(1, $result->getPdf()->PageNo());
    }

    public function testPdfContinuesAddedTextOnNewPage(): void
    {
        $pdf = (new PdfWriter())->write(new QrCode('QR Code'))->getPdf();
        $pdf->SetFont('Helvetica', '', 12);
        $pdf->SetY($pdf->GetPageHeight());
        $pdf->Cell(0, 5, 'Added text');

        $this->assertSame(2, $pdf->PageNo());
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
        // The link covers 320 x 320 mm from (7, 11), in points from the bottom left of the A4 page.
        $this->assertStringContainsString('/Rect [19.84 810.71 926.93 -96.38]', $result->getString());
    }
}
