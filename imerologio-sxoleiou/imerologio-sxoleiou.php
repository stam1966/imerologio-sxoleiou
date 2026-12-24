<?php
/**
 * Plugin Name:       Ημερολόγιο Σχολείου
 * Plugin URI:        https://github.com/stam1966/imerologio-sxoleiou
 * Update URI:        https://github.com/stam1966/imerologio-sxoleiou
 * Description:       Εμφανίζει τις δράσεις του σχολείου (λίστα, μηνιαία προβολή, επόμενες δράσεις, συνδρομή για κινητά). Ενημερώνεται από την εφαρμογή «Πρόγραμμα Δράσεων Σχολείου», χωρίς πίνακες και αρχεία.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Σταμάτης Κοκολόγος
 * License:           GPL-2.0-or-later
 * Text Domain:       imerologio-sxoleiou
 */

defined( 'ABSPATH' ) || exit;

define( 'IMEROLOGIO_SXOLEIOU_FILE', __FILE__ );
require_once __DIR__ . '/includes/data.php';
require_once __DIR__ . '/includes/view.php';
require_once __DIR__ . '/includes/admin.php';
require_once __DIR__ . '/includes/updater.php';

final class Imerologio_Sxoleiou {
	const VERSION = '1.0.0';
}
