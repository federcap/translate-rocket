<?php
/**
 * Import translations from WEB-T – eTranslation Multilingual.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Importers;

defined( 'ABSPATH' ) || exit;

/**
 * WEB-T is a fork of TranslatePress (read in its 2.0.8 code, 30/12/2026): same settings, same dictionary tables and
 * same meaning of the status column (1 machine, 2 reviewed by a person), all named «etm» instead of «trp». It does not
 * translate addresses, so there are no slugs to bring over. The tables stay after the plugin is deactivated.
 */
class WebTImporter extends TranslatePressImporter {

	protected function prefix(): string {
		return 'etm';
	}

	public function id(): string {
		return 'webt';
	}

	public function label(): string {
		return 'WEB-T – eTranslation Multilingual';
	}
}
