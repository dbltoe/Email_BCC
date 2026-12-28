<?php
/**
 * Email BCC -- admin language strings (English).
 *
 * BOX_CONFIGURATION_EMAIL_BCC is the menu label the installer registers.
 *
 * @package  EmailBcc
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 */

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

$define = [
    'BOX_CONFIGURATION_EMAIL_BCC' => 'Email BCC',
    'TEXT_EMAIL_BCC_LIMIT_INVALID' => 'Most Copies Per Send was not saved: enter a whole number, 0 or higher.',
    'TEXT_EMAIL_BCC_PAUSED' => 'Email BCC has stopped sending copies because the mail server refused this address three times in a row: %s. Customers still get their emails. Correct the address under Configuration &gt; Email BCC, then set Send Copies? back to true.',
];

return $define;
