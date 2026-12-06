<?php

declare(strict_types=1);

namespace Endroid\QrCode\Bacon;

use BaconQrCode\Common\Version;
use BaconQrCode\Encoder\Encoder;
use Endroid\QrCode\Matrix\Matrix;
use Endroid\QrCode\Matrix\MatrixFactoryInterface;
use Endroid\QrCode\Matrix\MatrixInterface;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\QrCodeInterface;

final readonly class MatrixFactory implements MatrixFactoryInterface
{
    #[\Override]
    public function create(QrCodeInterface $qrCode): MatrixInterface
    {
        $baconErrorCorrectionLevel = ErrorCorrectionLevelConverter::convertToBaconErrorCorrectionLevel(
            $qrCode->getErrorCorrectionLevel(),
        );
        $encoding = strval($qrCode->getEncoding());
        $baconQrCode = Encoder::encode($qrCode->getData(), $baconErrorCorrectionLevel, $encoding);

        $minimumVersion = $qrCode instanceof QrCode ? $qrCode->getMinimumVersion() : 1;
        if ($baconQrCode->getVersion()->getVersionNumber() < $minimumVersion) {
            $baconQrCode = Encoder::encode(
                $qrCode->getData(),
                $baconErrorCorrectionLevel,
                $encoding,
                Version::getVersionForNumber($minimumVersion),
            );
        }

        $baconMatrix = $baconQrCode->getMatrix();

        $blockValues = [];
        $columnCount = $baconMatrix->getWidth();
        $rowCount = $baconMatrix->getHeight();
        for ($rowIndex = 0; $rowIndex < $rowCount; ++$rowIndex) {
            $blockValues[$rowIndex] = [];
            for ($columnIndex = 0; $columnIndex < $columnCount; ++$columnIndex) {
                $blockValues[$rowIndex][$columnIndex] = 1 === $baconMatrix->get($columnIndex, $rowIndex) ? 1 : 0;
            }
        }

        return new Matrix($blockValues, $qrCode->getSize(), $qrCode->getMargin(), $qrCode->getRoundBlockSizeMode());
    }
}
