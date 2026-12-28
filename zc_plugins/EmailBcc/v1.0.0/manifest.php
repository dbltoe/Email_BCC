<?php
/**
 * Email BCC -- plugin manifest.
 *
 * The description is echoed as raw HTML in the Plugin Manager's info panel,
 * so the ReadMe, Settings, Forum Thread and GitHub buttons go here, on one row.
 *
 * ReadMe opens README.md through the plugin's own admin page
 * (index.php?cmd=email_bcc_readme): behind the admin login, superusers only,
 * in its own window. Forum Thread and GitHub go off-site, so they open in a
 * new window with rel="noopener noreferrer"; each is left out while its
 * address is empty.
 *
 * On v2.2 and later the description is refreshed from this file on every
 * Plugin Manager scan; on v2.0 and v2.1 it is captured once and only this
 * plugin's installer refreshes it (at Install, Upgrade and Uninstall).
 *
 * @package  EmailBcc
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 */

$ebccReadmeUrl = 'index.php?cmd=email_bcc_readme';
// Zen Cart 3.0.0 reads every manifest on every admin page, early, before
// admin access is set up: zen_is_superuser() there is a fatal. Ask only once
// SUPERUSER_PROFILE exists.
$ebccShowReadme = true;
if (function_exists('zen_is_superuser') && defined('SUPERUSER_PROFILE')) {
    $ebccShowReadme = zen_is_superuser();
}
$ebccGithubUrl = 'https://github.com/dbltoe/Email_BCC';
$ebccForumUrl = 'https://www.zen-cart.com/threads/207598?page=1#post-1348612';

/**
 * The Settings button: this plugin's Configuration page, shown only once the
 * plugin is installed. Its gID is assigned at install, so it's read from the
 * admin page the installer registers. Guarded so a manifest read with no
 * database just leaves the button out.
 */
$ebccSettingsUrl = '';
if (defined('IS_ADMIN_FLAG') && IS_ADMIN_FLAG === true && defined('TABLE_ADMIN_PAGES')
    && isset($GLOBALS['db']) && is_object($GLOBALS['db'])) {
    $ebccPage = $GLOBALS['db']->Execute(
        "SELECT page_params FROM " . TABLE_ADMIN_PAGES . " WHERE page_key = 'configEmailBcc' LIMIT 1"
    );
    if (!$ebccPage->EOF) {
        $ebccSettingsUrl = 'index.php?cmd=configuration&' . $ebccPage->fields['page_params'];
    }
}

$ebccGap = '4px';
$ebccButtonStyle = ' style="margin:0 ' . $ebccGap . ' 0 0;padding-left:8px;padding-right:8px"';
$ebccButton = static function ($url, $label, $newTab) use ($ebccButtonStyle) {
    return '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"'
        . ($newTab ? ' target="_blank" rel="noopener noreferrer"' : '')
        . ' class="btn btn-primary" role="button"' . $ebccButtonStyle . '>' . $label . '</a>';
};

$ebccLinks =
    '<div style="margin:10px 0 0;padding:0 0 0 ' . $ebccGap . '">'
    . ($ebccShowReadme ? $ebccButton($ebccReadmeUrl, 'ReadMe', true) : '')
    . ($ebccSettingsUrl !== '' ? $ebccButton($ebccSettingsUrl, 'Settings', false) : '')
    . ($ebccForumUrl !== '' ? $ebccButton($ebccForumUrl, 'Forum Thread', true) : '')
    . ($ebccGithubUrl !== '' ? $ebccButton($ebccGithubUrl, 'GitHub', true) : '')
    . '</div>';

return [
    'pluginVersion' => 'v1.0.0',
    'pluginName' => 'Email BCC',
    'pluginDescription' =>
        'Sends a blind copy of your store\'s outgoing emails to any address you choose, so you see exactly what '
        . 'your customers receive. Pick the kinds of email to copy: order confirmations, order status updates, '
        . 'welcome emails, admin Send Email, gift certificates and coupons, and emails from other plugins. Zen '
        . 'Cart\'s password and login emails are never copied. Settings are under Configuration &gt; Email BCC.'
        . $ebccLinks,
    'pluginAuthor' => 'myZenCartZone.com (dbltoe)',
    'pluginId' => 0, // the Plugins Library listing id, once it has one
    'zcVersions' => ['v2.0.0', 'v2.0.1', 'v2.0.2', 'v2.1.0', 'v2.1.1', 'v2.2.0', 'v2.2.1', 'v2.2.2', 'v2.2.3', 'v2.3.0', 'v3.0.0'],
    'changelog' => 'changelog.txt',
    'github_repo' => $ebccGithubUrl,
    'pluginGroups' => [],
];
