<?php
/** The installer: settings, menu page, upgrade over a store's own values, uninstall. */

require __DIR__ . '/_bootstrap.php';

define('IS_ADMIN_FLAG', true);
foreach (['CONFIGURATION', 'CONFIGURATION_GROUP', 'PLUGIN_CONTROL', 'ADMIN_PAGES'] as $t) {
    define('TABLE_' . $t, 'zen_' . strtolower($t));
}
$GLOBALS['pages'] = [];
function zen_register_admin_page($key, $lang, $file, $params, $menu, $display, $sort)
{
    $GLOBALS['pages'][$key] = compact('lang', 'file', 'params', 'menu', 'display');
}
function zen_deregister_admin_pages($keys)
{
    foreach ((array)$keys as $k) {
        unset($GLOBALS['pages'][$k]);
    }
}
function zen_record_admin_activity($message, $severity)
{
    $GLOBALS['activity'][] = $message;
}

/** Holds the group and configuration rows, so a second run meets what the first left. */
class EbStoreDb extends EbDb
{
    public $group = 0;
    public $rows = [];

    public function Execute($sql, $limit = null, $cache = false, $seconds = 0, $remove = false)
    {
        parent::Execute($sql);
        $sql = end($this->log);
        if (strpos($sql, 'INSERT INTO zen_configuration_group') === 0) {
            $this->group = 77;
        } elseif (strpos($sql, 'DELETE FROM zen_configuration_group') === 0) {
            $this->group = 0;
        } elseif (preg_match('~^SELECT (MAX\()?configuration_group_id~', $sql) === 1) {
            return new EbResult($this->group ? [['configuration_group_id' => $this->group, 'id' => $this->group]] : []);
        } elseif (preg_match("~^INSERT IGNORE INTO zen_configuration .*?VALUES \('(.*?)', '(EMAIL_BCC_\w+)', '(.*?)', '~", $sql, $m) === 1) {
            $this->rows += [$m[2] => ['value' => $m[3], 'title' => $m[1]]];
        } elseif (preg_match("~^UPDATE zen_configuration SET configuration_title.*configuration_group_id = (\d+).*WHERE configuration_key = '(\w+)'~", $sql, $m) === 1) {
            $this->rows[$m[2]]['group'] = (int)$m[1];
            $this->rows[$m[2]]['sql'] = $sql;
        } elseif (preg_match("~^DELETE FROM zen_configuration WHERE configuration_key IN \((.*)\)~", $sql, $m) === 1) {
            preg_match_all("~'(\w+)'~", $m[1], $keys);
            $this->rows = array_diff_key($this->rows, array_flip($keys[1]));
        } elseif (strpos($sql, 'FROM zen_admin_pages') !== false) {
            $p = $GLOBALS['pages']['configEmailBcc'] ?? null;
            return new EbResult($p ? [['page_params' => $p['params']]] : []);
        }
        return new EbResult();
    }
}

require __DIR__ . '/stubs/ScriptedInstallerBase.inc';
require eb_plugin_dir() . '/Installer/ScriptedInstaller.php';
$db = new EbStoreDb();
$GLOBALS['db'] = $db;
$installer = new ScriptedInstaller($db, null);

section('install');
check('returns true', $installer->doInstall() === true);
$visible = ['EMAIL_BCC_STATUS' => 'true', 'EMAIL_BCC_ADDRESSES' => '', 'EMAIL_BCC_ORDERS' => 'true', 'EMAIL_BCC_ORDER_STATUS' => 'true', 'EMAIL_BCC_WELCOME' => 'false',
    'EMAIL_BCC_DIRECT' => 'false', 'EMAIL_BCC_GIFTS' => 'false', 'EMAIL_BCC_OTHER' => 'false', 'EMAIL_BCC_BULK_LIMIT' => '10'];
$hidden = ['EMAIL_BCC_REJECTIONS' => '0', 'EMAIL_BCC_PAUSED' => ''];
check('the settings and their first values are as agreed', array_column_keep($db->rows, 'value') === $visible + $hidden);
check('nine are on the plugin\'s page, two in the hidden group 6', array_count_values(array_column($db->rows, 'group')) === [77 => 9, 6 => 2]);
check('every setting the code reads is installed', (static function () use ($db) {
    preg_match_all("~'(EMAIL_BCC_[A-Z_]+)'~", file_get_contents(eb_plugin_dir() . '/shared/EmailBccObserver.php'), $m);
    return array_diff(array_unique($m[1]), array_keys($db->rows)) === [];
})());
check('addresses are checked by core\'s own rule, the limit as a whole number', strpos($db->rows['EMAIL_BCC_ADDRESSES']['sql'], 'sanitizeEmailNullOK') !== false && strpos($db->rows['EMAIL_BCC_BULK_LIMIT']['sql'], 'FILTER_VALIDATE_INT') !== false);
$json = [];
foreach ($db->rows as $row) {
    if (preg_match("~val_function = '(.*?)' WHERE~", $row['sql'], $m) === 1) {
        $json[] = json_decode(stripslashes($m[1]), true);
    }
}
check('both rules are valid JSON', count($json) === 2 && !in_array(null, $json, true));
$lang = require eb_plugin_dir() . '/admin/includes/languages/english/extra_definitions/lang.email_bcc.php';
check('the limit\'s error text exists', isset($lang[$json[1]['error']]));
check('Configuration > Email BCC is registered and labeled', $GLOBALS['pages'] === ['configEmailBcc' => ['lang' => 'BOX_CONFIGURATION_EMAIL_BCC', 'file' => 'FILENAME_CONFIGURATION', 'params' => 'gID=77', 'menu' => 'configuration', 'display' => 'Y']] && isset($lang['BOX_CONFIGURATION_EMAIL_BCC']));
check('the saved description has the Settings button', strpos($db->matching('UPDATE zen_plugin_control')[0], 'index.php?cmd=configuration&amp;gID=77') !== false);

section('upgrade keeps the store\'s values');
$db->rows['EMAIL_BCC_ADDRESSES']['value'] = 'me@example.com';
check('returns true', $installer->doUpgrade('v0.9.0') === true && $installer->doUpgrade() === true);
check('address kept, no second group, one menu entry', $db->rows['EMAIL_BCC_ADDRESSES']['value'] === 'me@example.com' && count($db->matching('INSERT INTO zen_configuration_group')) === 1 && count($GLOBALS['pages']) === 1);
check('no statement in install or upgrade writes an existing value', $db->matching('SET configuration_value') === []);

section('uninstall');
check('returns true and leaves no row, group or page', $installer->doUninstall() === true && $db->rows === [] && $db->group === 0 && $GLOBALS['pages'] === []);
$updates = $db->matching('UPDATE zen_plugin_control');
check('the description loses its Settings button', strpos(end($updates), '>Settings<') === false);

function array_column_keep(array $rows, $column)
{
    return array_map(static function ($r) use ($column) {
        return $r[$column];
    }, $rows);
}
eb_done('installer');
