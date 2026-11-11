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
