<?php

declare(strict_types=1);

use App\Contracts\QrRenderer;
use App\Infrastructure\Tickets\SvgQrRenderer;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * @return array<string, array{0: callable(): QrRenderer}>
 */
dataset('qr_renderers', [
    'svg' => [
        static fn (): QrRenderer => app(QrRenderer::class),
    ],
]);

it('renders deterministic, valid SVG QR markup without embedding raw payload text', function (callable $factory): void {
    /** @var QrRenderer $renderer */
    $renderer = $factory();
    $payloadA = 'RC1.ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $payloadB = 'RC1.765432ZYXWVUTSRQPONMLKJIHGFEDCBA';

    $svgA1 = $renderer->renderSvg($payloadA);
    $svgA2 = $renderer->renderSvg($payloadA);
    $svgB = $renderer->renderSvg($payloadB);

    expect($svgA1)
        ->toBe($svgA2)
        ->not->toBe($svgB)
        ->toContain('<svg')
        ->toContain('xmlns="http://www.w3.org/2000/svg"')
        ->toContain('</svg>')
        ->toContain('<path')
        ->not->toContain($payloadA);

    $xml = simplexml_load_string($svgA1);
    expect($xml)->not->toBeFalse();
})->with('qr_renderers')->group('T-TK-05');

it('rejects empty payloads in QrRenderer implementations', function (callable $factory): void {
    /** @var QrRenderer $renderer */
    $renderer = $factory();

    expect(static fn (): string => $renderer->renderSvg(''))
        ->toThrow(InvalidArgumentException::class);

    expect(static fn (): string => $renderer->renderSvg('   '))
        ->toThrow(InvalidArgumentException::class);
})->with('qr_renderers')->group('T-TK-05');

it('binds QrRenderer to SvgQrRenderer with error correction level M and 4-module quiet zone', function (): void {
    $renderer = app(QrRenderer::class);
    $payload = 'RC1.MZXW6YTBOI234567MZXW6YTBOI234567';

    $expected = (new Writer(
        new ImageRenderer(
            new RendererStyle(280, 4),
            new SvgImageBackEnd,
        ),
    ))->writeString($payload, Encoder::DEFAULT_BYTE_MODE_ENCODING, ErrorCorrectionLevel::M());

    expect($renderer)->toBeInstanceOf(SvgQrRenderer::class)
        ->and($renderer->renderSvg($payload))->toBe($expected);
})->group('T-TK-05');
