<?php

declare(strict_types=1);

namespace Endroid\QrCode\Encoding;

final readonly class Encoding implements EncodingInterface
{
    private string $value;

    public function __construct(string $value)
    {
        if ('utf-8' === strtolower($value) || 'utf8' === strtolower($value)) {
            $this->value = 'UTF-8';

            return;
        }

        if (!function_exists('mb_list_encodings')) {
            throw new \Exception(
                'Unable to validate encoding: make sure the mbstring extension is installed and enabled',
            );
        }

        foreach (mb_list_encodings() as $encoding) {
            $names = [$encoding, ...mb_encoding_aliases($encoding)];
            foreach ($names as $name) {
                if (strtolower($name) === strtolower($value)) {
                    $this->value = $encoding;

                    return;
                }
            }
        }

        throw new \Exception(sprintf(
            'Invalid encoding "%s": choose one of ' . implode(', ', mb_list_encodings()),
            $value,
        ));
    }

    #[\Override]
    public function __toString(): string
    {
        return $this->value;
    }
}
