<?php
/**
 * Email BCC -- admin observer: copies the emails the admin sends, and tells
 * the store owner when copies have been paused.
 *
 * Zen Cart finds auto.*.php by itself; an auto_loader entry would load it twice.
 *
 * @package  EmailBcc
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 */

if (!defined('IS_ADMIN_FLAG') || IS_ADMIN_FLAG !== true) {
    die('Illegal Access');
}

if (!class_exists('EmailBccObserver', false)) {
    require_once dirname(__DIR__, 4) . '/shared/EmailBccObserver.php';
}

class zcObserverEmailBccAdmin extends EmailBccObserver
{
    public function __construct()
    {
        parent::__construct();
        $this->showPausedNotice();
    }

    /**
     * After a pause, say so on the admin home page and the Configuration pages
     * until the store owner switches copies back on or removes the addresses.
     *
     * @return void
     */
    protected function showPausedNotice()
    {
        global $messageStack;

        $addresses = self::setting('EMAIL_BCC_PAUSED');
        if ($addresses === '') {
            return;
        }
        if (self::setting('EMAIL_BCC_STATUS') === 'true' || self::setting('EMAIL_BCC_ADDRESSES') === '') {
            self::store('EMAIL_BCC_PAUSED', '');
            return;
        }

        $page = isset($_GET['cmd']) ? (string)$_GET['cmd'] : 'home';
        if (!in_array($page, ['home', 'index', 'configuration'], true) || !is_object($messageStack) || !defined('TEXT_EMAIL_BCC_PAUSED')) {
            return;
        }
        $messageStack->add(sprintf(TEXT_EMAIL_BCC_PAUSED, htmlspecialchars($addresses, ENT_QUOTES, 'UTF-8')), 'warning');
    }
}
