<?php
/**
 * Class QROptions
 *
 * @created      08.12.2015
 * @author       Smiley <smiley@chillerlan.net>
 * @copyright    2015 Smiley
 * @license      MIT
 */

namespace Gatecraft\Lib\chillerlan\QRCode;

use Gatecraft\Lib\chillerlan\Settings\SettingsContainerAbstract;

if (!defined('ABSPATH')) exit;

/**
 * The QRCode settings container
 */
class QROptions extends SettingsContainerAbstract{
	use QROptionsTrait;
}
