<?php
declare(strict_types=1);

namespace Gatecraft;

use WP_User, WP_Error, WP_Session_Tokens, WP_CLI, RuntimeException, Throwable, Exception, DateTime, DateTimeImmutable, ZipArchive;

if (!defined('ABSPATH')) exit;

use Gatecraft\Lib\chillerlan\QRCode\{QRCode, QROptions};
use Gatecraft\Lib\chillerlan\QRCode\Common\EccLevel;
use Gatecraft\Lib\chillerlan\QRCode\Output\{QRMarkupSVG, QRGdImagePNG, QROutputInterface};

function qr_svg(string $data): string
{
    $o = new QROptions([
        'outputType' => QROutputInterface::CUSTOM,
        'outputInterface' => QRMarkupSVG::class,
        'outputBase64' => false,
        'eccLevel' => EccLevel::M,
        'addQuietzone' => true,
        'quietzoneSize' => 2,
        'svgAddXmlHeader' => false,
        'drawLightModules' => false,
        'connectPaths' => true,
    ]);
    return (new QRCode($o))->render($data);
}

function qr_png(string $data, int $scale = 8): string
{
    $o = new QROptions([
        'outputType' => QROutputInterface::CUSTOM,
        'outputInterface' => QRGdImagePNG::class,
        'outputBase64' => false,
        'eccLevel' => EccLevel::M,
        'scale' => $scale,
        'addQuietzone' => true,
        'quietzoneSize' => 2,
    ]);
    return (new QRCode($o))->render($data);
}

/*
 * The QR code on a ticket (booking page, printable tickets, ticket emails). An add-on can draw it in its own design
 * through the filters below; the code inside never changes. Anything unusable, or an error while drawing, falls back
 * to the standard code, so a ticket always scans.
 */
function ticket_qr_svg(string $code): string
{
    try {
        $svg = apply_filters('gatecraft_ticket_qr_svg', '', $code);
        if (is_string($svg) && str_starts_with($svg, '<svg')) return $svg;
    } catch (\Throwable $e) {
        unset($e);
    }
    return qr_svg($code);
}

function ticket_qr_png(string $code, int $scale = 8): string
{
    try {
        $png = apply_filters('gatecraft_ticket_qr_png', '', $code, $scale);
        if (is_string($png) && str_starts_with($png, "\x89PNG")) return $png;
    } catch (\Throwable $e) {
        unset($e);
    }
    return qr_png($code, $scale);
}
