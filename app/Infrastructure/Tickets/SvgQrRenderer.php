<?php

declare(strict_types=1);

namespace App\Infrastructure\Tickets;

use App\Contracts\QrRenderer;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use InvalidArgumentException;

final class SvgQrRenderer implements QrRenderer
{
    private const int SIZE_PX = 280;

    private const int QUIET_ZONE_MODULES = 4;

    public function renderSvg(string $payload): string
    {
        if (trim($payload) === '') {
            throw new InvalidArgumentException('QR payload cannot be empty.');
        }

        $writer = new Writer(
            new ImageRenderer(
                new RendererStyle(self::SIZE_PX, self::QUIET_ZONE_MODULES),
                new SvgImageBackEnd,
            ),
        );

        return $writer->writeString(
            $payload,
            Encoder::DEFAULT_BYTE_MODE_ENCODING,
            ErrorCorrectionLevel::M(),
        );
    }
}
