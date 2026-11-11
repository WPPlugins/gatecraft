<?php
/**
 * Class ThrowOnInvalidProperty
 *
 * @created      31/10/2025
 * @author       smiley <smiley@chillerlan.net>
 * @copyright    2025 smiley
 * @license      MIT
 */
declare(strict_types=1);

namespace Gatecraft\Lib\chillerlan\Settings\Attributes;

use Attribute;

if (!defined('ABSPATH')) exit;

/**
 * Tells the magic get/set methods whether to throw when a properety is inaccessible
 *
 * @see \Gatecraft\Lib\chillerlan\Settings\SettingsContainerAbstract::throwOnInvalidProperty()
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class ThrowOnInvalidProperty{

	public function __construct(
		public readonly bool $throwOnInvalid,
	){}

}
