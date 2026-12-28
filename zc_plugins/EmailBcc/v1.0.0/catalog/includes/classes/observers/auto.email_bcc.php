<?php
/**
 * Email BCC -- storefront observer. Everything it does is in the shared class.
 *
 * Zen Cart finds auto.*.php by itself; an auto_loader entry would load it twice.
 *
 * @package  EmailBcc
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 */

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

if (!class_exists('EmailBccObserver', false)) {
    require_once dirname(__DIR__, 4) . '/shared/EmailBccObserver.php';
}

class zcObserverEmailBcc extends EmailBccObserver
{
}
