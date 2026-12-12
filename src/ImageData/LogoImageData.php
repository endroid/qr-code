<?php

declare(strict_types=1);

namespace Endroid\QrCode\ImageData;

use Endroid\QrCode\Logo\LogoInterface;

final readonly class LogoImageData
{
    private function __construct(
        private string $data,
        private ?\GdImage $image,
        private string $mimeType,
        private int $width,
        private int $height,
        private bool $punchoutBackground,
    ) {}

    public static function createForLogo(LogoInterface $logo): self
    {
        error_clear_last();
        $data = @file_get_contents($logo->getPath());

        if (!is_string($data)) {
            $errorDetails = error_get_last()['message'] ?? 'invalid data';
            throw new \Exception(sprintf(
                'Could not read logo image data from path "%s": %s',
                $logo->getPath(),
                $errorDetails,
            ));
        }

        $mimeType = false !== filter_var($logo->getPath(), FILTER_VALIDATE_URL)
            ? self::detectMimeTypeFromUrl($logo->getPath())
            : self::detectMimeTypeFromPath($logo->getPath());

        $width = $logo->getResizeToWidth();
        $height = $logo->getResizeToHeight();

        if ('image/svg+xml' === $mimeType) {
            if (null === $width || null === $height) {
                throw new \Exception('SVG Logos require an explicitly set resize width and height');
            }

            return new self($data, null, $mimeType, $width, $height, $logo->getPunchoutBackground());
        }

        error_clear_last();
        $image = function_exists('imagecreatefromstring') ? @imagecreatefromstring($data) : null;

        if (false === $image) {
            $errorDetails = error_get_last()['message'] ?? 'invalid data';
            throw new \Exception(sprintf(
                'Unable to parse image data at path "%s": %s',
                $logo->getPath(),
                $errorDetails,
            ));
        }

        $size = null === $image ? @getimagesizefromstring($data) : [imagesx($image), imagesy($image)];
        if (false === $size || min($size[0], $size[1]) <= 0) {
            throw new \Exception(sprintf(
                'Unable to parse image data at path "%s": invalid dimensions',
                $logo->getPath(),
            ));
        }
        [$sourceWidth, $sourceHeight] = $size;

        [$width, $height] = match (true) {
            null !== $width => [$width, $height ?? intval(($sourceHeight * $width) / $sourceWidth)],
            null !== $height => [intval(($sourceWidth * $height) / $sourceHeight), $height],
            default => [$sourceWidth, $sourceHeight],
        };

        return new self($data, $image, $mimeType, $width, $height, $logo->getPunchoutBackground());
    }

    public function getData(): string
    {
        return $this->data;
    }

    public function getImage(): \GdImage
    {
        if ('image/svg+xml' === $this->mimeType) {
            throw new \Exception('SVG Images have no image resource');
        }

        if (null === $this->image) {
            throw new \Exception('Function "imagecreatefromstring" does not exist: check your GD installation');
        }

        return $this->image;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function getWidth(): int
    {
        return $this->width;
    }

    public function getHeight(): int
    {
        return $this->height;
    }

    public function getPunchoutBackground(): bool
    {
        return $this->punchoutBackground;
    }

    public function createDataUri(): string
    {
        return 'data:' . $this->mimeType . ';base64,' . base64_encode($this->data);
    }

    private static function detectMimeTypeFromUrl(string $url): string
    {
        /** @var array<string|int, string|list<string>>|false $headers */
        $headers = get_headers($url, associative: true);

        if (!is_array($headers)) {
            throw new \Exception(sprintf(
                'Could not retrieve headers to determine content type for logo URL "%s"',
                $url,
            ));
        }

        $headers = array_combine(array_map(static fn(string|int $key): string => strtolower(strval(
            $key,
        )), array_keys($headers)), $headers);

        if (null === ($headers['content-type'] ?? null)) {
            throw new \Exception(sprintf('Content type could not be determined for logo URL "%s"', $url));
        }

        return is_array($headers['content-type'])
            ? $headers['content-type'][1] ?? throw new \TypeError(sprintf(
                'Content type could not be determined for logo URL "%s"',
                $url,
            ))
            : $headers['content-type'];
    }

    private static function detectMimeTypeFromPath(string $path): string
    {
        if (!function_exists('mime_content_type')) {
            throw new \Exception('You need the ext-fileinfo extension to determine logo mime type');
        }

        error_clear_last();
        $mimeType = @mime_content_type($path);

        if (!is_string($mimeType)) {
            $errorDetails = error_get_last()['message'] ?? 'invalid data';
            throw new \Exception(sprintf('Could not determine mime type: %s', $errorDetails));
        }

        if (!preg_match('#^image/#', $mimeType)) {
            throw new \Exception('Logo path is not an image');
        }

        // Passing mime type image/svg results in invisible images
        if ('image/svg' === $mimeType) {
            return 'image/svg+xml';
        }

        return $mimeType;
    }
}
