<?php
/**
 * Email BCC -- Plugin Manager installer.
 *
 * Uses only executeInstallerSql(), which every release from v2.0.0 to v3.0.0
 * has. Every step can be run again safely, so an upgrade is the install run
 * once more. It loads no class of the plugin: during an upgrade the old
 * version's copy is already in memory.
 *
 * @package  EmailBcc
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 */

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

class ScriptedInstaller extends ScriptedInstallBase
{
    const CONFIG_GROUP_TITLE = 'Email BCC';
    const ADMIN_PAGE_KEYS = ['configEmailBcc'];
    const PLUGIN_KEY = 'EmailBcc';

    /**
     * Core's hidden group, for the two values the plugin keeps for itself.
     */
    const HIDDEN_GROUP = 6;

    protected function executeInstall()
    {
        $groupId = $this->ebccGetOrCreateConfigGroup();
        if ($groupId === 0) {
            return false;
        }
        foreach ($this->ebccSettings($groupId) as $setting) {
            if (!$this->ebccSaveSetting($setting)) {
                return false;
            }
        }

        // zen_register_admin_page() is a plain INSERT, so clear first.
        zen_deregister_admin_pages(self::ADMIN_PAGE_KEYS);
        zen_register_admin_page('configEmailBcc', 'BOX_CONFIGURATION_EMAIL_BCC', 'FILENAME_CONFIGURATION', 'gID=' . $groupId, 'configuration', 'Y', $groupId);

        $this->ebccRefreshDescription();
        $this->ebccLog('Email BCC: installed/upgraded. No copy is sent until an address is entered under Configuration, Email BCC.');

        return true;
    }

    protected function executeUpgrade($oldVersion = null)
    {
        return $this->executeInstall();
    }

    protected function executeUninstall()
    {
        zen_deregister_admin_pages(self::ADMIN_PAGE_KEYS);

        $this->executeInstallerSql("DELETE FROM " . TABLE_CONFIGURATION . " WHERE configuration_key IN ('" . implode("', '", array_column($this->ebccSettings(0), 'key')) . "')");
        $this->executeInstallerSql("DELETE FROM " . TABLE_CONFIGURATION_GROUP . " WHERE configuration_group_title = '" . self::CONFIG_GROUP_TITLE . "' LIMIT 1");

        $this->ebccRefreshDescription();
        $this->ebccLog('Email BCC: uninstalled. Its settings were removed and no more copies are sent.');

        return true;
    }

    protected function ebccGetConfigGroupId()
    {
        $found = $this->dbConn->Execute(
            "SELECT configuration_group_id
               FROM " . TABLE_CONFIGURATION_GROUP . "
              WHERE configuration_group_title = '" . self::CONFIG_GROUP_TITLE . "'
              LIMIT 1"
        );

        return $found->EOF ? 0 : (int)$found->fields['configuration_group_id'];
    }

    protected function ebccGetOrCreateConfigGroup()
    {
        $groupId = $this->ebccGetConfigGroupId();
        if ($groupId > 0) {
            return $groupId;
        }
        $created = $this->executeInstallerSql(
            "INSERT INTO " . TABLE_CONFIGURATION_GROUP . "
                (configuration_group_title, configuration_group_description, sort_order, visible)
             VALUES
                ('" . self::CONFIG_GROUP_TITLE . "', 'Sends a blind copy of outgoing emails to the addresses you choose.', 0, 1)"
        );
        if ($created === false) {
            return 0;
        }
        // The new id can't be read back through a query already cached on this page, so ask differently.
        $found = $this->dbConn->Execute(
            "SELECT MAX(configuration_group_id) AS id
               FROM " . TABLE_CONFIGURATION_GROUP . "
              WHERE configuration_group_title = '" . self::CONFIG_GROUP_TITLE . "'"
        );
        $groupId = (int)$found->fields['id'];
        if ($groupId > 0) {
            // Zen Cart convention: a group's sort_order matches its id.
            $this->executeInstallerSql("UPDATE " . TABLE_CONFIGURATION_GROUP . " SET sort_order = $groupId WHERE configuration_group_id = $groupId LIMIT 1");
        }

        return $groupId;
    }

    /**
     * INSERT IGNORE leaves an existing value alone (it belongs to the store
     * owner); the UPDATE brings the wording and order up to this version.
     */
    protected function ebccSaveSetting(array $setting)
    {
        $title = $this->dbConn->prepare_input($setting['title']);
        $key = $this->dbConn->prepare_input($setting['key']);
        $description = $this->dbConn->prepare_input($setting['description']);
        $setFunction = $this->ebccSqlOrNull($setting['set_function'] ?? '');
        $valFunction = $this->ebccSqlOrNull($setting['val_function'] ?? '');
        $groupId = (int)$setting['group'];
        $sort = (int)$setting['sort_order'];

        $inserted = $this->executeInstallerSql(
            "INSERT IGNORE INTO " . TABLE_CONFIGURATION . "
                (configuration_title, configuration_key, configuration_value, configuration_description,
                 configuration_group_id, sort_order, date_added, set_function, val_function)
             VALUES
                ('$title', '$key', '" . $this->dbConn->prepare_input($setting['value']) . "', '$description',
                 $groupId, $sort, now(), $setFunction, $valFunction)"
        );
        if ($inserted === false) {
            return false;
        }

        return $this->executeInstallerSql(
            "UPDATE " . TABLE_CONFIGURATION . "
                SET configuration_title = '$title',
                    configuration_description = '$description',
                    configuration_group_id = $groupId,
                    sort_order = $sort,
                    set_function = $setFunction,
                    val_function = $valFunction
              WHERE configuration_key = '$key'
              LIMIT 1"
        ) !== false;
    }

    protected function ebccSqlOrNull($value)
    {
        return $value === '' ? 'NULL' : "'" . $this->dbConn->prepare_input($value) . "'";
    }

    /**
     * Every configuration row this plugin owns.
     */
    protected function ebccSettings($groupId)
    {
        $boolean = "zen_cfg_select_option(array('true', 'false'), ";
        // Core's own check for its "Send Copy of ... Emails To" settings.
        $emailList = '{"error":"TEXT_EMAIL_ADDRESS_VALIDATE","id":"FILTER_CALLBACK","options":{"options":["configurationValidation","sanitizeEmailNullOK"]}}';
        $wholeNumber = '{"error":"TEXT_EMAIL_BCC_LIMIT_INVALID","id":"FILTER_VALIDATE_INT","options":{"options":{"min_range":0}}}';

        $settings = [
            [
                'key' => 'EMAIL_BCC_STATUS',
                'title' => 'Send Copies?',
                'value' => 'true',
                'description' => 'The main switch. <strong>false</strong> stops every copy without losing your settings. The plugin sets this to false itself if your mail server refuses the copy address three times in a row.',
                'set_function' => $boolean,
            ],
            [
                'key' => 'EMAIL_BCC_ADDRESSES',
                'title' => 'Send Copies To:',
                'value' => '',
                'description' => 'One or more email addresses, separated by commas. Customers never see them. Nothing is copied while this is empty.',
                'val_function' => $emailList,
            ],
            [
                'key' => 'EMAIL_BCC_ORDERS',
                'title' => 'Copy Order Confirmations?',
                'value' => 'true',
                'description' => 'The confirmation a customer gets after checkout. If you also use <em>Send Copy of Order Confirmation Emails To</em> under Email Options with the same address, you will get both.',
                'set_function' => $boolean,
            ],
            [
                'key' => 'EMAIL_BCC_ORDER_STATUS',
                'title' => 'Copy Order Status Updates?',
                'value' => 'true',
                'description' => 'The email a customer gets when you update an order and notify them.',
                'set_function' => $boolean,
            ],
            [
                'key' => 'EMAIL_BCC_WELCOME',
                'title' => 'Copy Welcome Emails?',
                'value' => 'false',
                'description' => 'The email a customer gets after creating an account.',
                'set_function' => $boolean,
            ],
            [
                'key' => 'EMAIL_BCC_DIRECT',
                'title' => 'Copy Admin Send Email?',
                'value' => 'false',
                'description' => 'Emails written on the admin\'s Send Email page.',
                'set_function' => $boolean,
            ],
            [
                'key' => 'EMAIL_BCC_GIFTS',
                'title' => 'Copy Gift Certificates And Coupons?',
                'value' => 'false',
                'description' => '<strong>These emails contain codes that can be spent.</strong> Turn this on only if everyone who reads the copies may see them.',
                'set_function' => $boolean,
            ],
            [
                'key' => 'EMAIL_BCC_OTHER',
                'title' => 'Copy All Other Emails?',
                'value' => 'false',
                'description' => 'Emails to customers that fit none of the kinds above, including those sent by other plugins.',
                'set_function' => $boolean,
            ],
            [
                'key' => 'EMAIL_BCC_BULK_LIMIT',
                'title' => 'Most Copies Per Send:',
                'value' => '10',
                'description' => 'When one Send Email, gift certificate, coupon or other plugin\'s email goes to many customers at once, stop copying after this many. The customers still get theirs. 0 means no limit.',
                'val_function' => $wholeNumber,
            ],
            [
                'key' => 'EMAIL_BCC_REJECTIONS',
                'title' => 'Email BCC: rejections in a row',
                'value' => '0',
                'description' => 'Kept by the Email BCC plugin.',
                'group' => self::HIDDEN_GROUP,
            ],
            [
                'key' => 'EMAIL_BCC_PAUSED',
                'title' => 'Email BCC: address that caused a pause',
                'value' => '',
                'description' => 'Kept by the Email BCC plugin.',
                'group' => self::HIDDEN_GROUP,
            ],
        ];

        $sort = 0;
        foreach ($settings as &$setting) {
            $sort += 10;
            $setting['sort_order'] = $sort;
            $setting['group'] = $setting['group'] ?? $groupId;
        }
        unset($setting);

        return $settings;
    }

    /**
     * v2.0 and v2.1 store the manifest's description only once, before Install,
     * so save it again now that the Settings page exists (or no longer does).
     */
    protected function ebccRefreshDescription()
    {
        $manifest = require dirname(__DIR__) . '/manifest.php';

        return $this->executeInstallerSql(
            "UPDATE " . TABLE_PLUGIN_CONTROL . "
                SET description = '" . $this->dbConn->prepare_input($manifest['pluginDescription']) . "'
              WHERE unique_key = '" . self::PLUGIN_KEY . "'
              LIMIT 1"
        );
    }

    protected function ebccLog($message)
    {
        if (function_exists('zen_record_admin_activity')) {
            zen_record_admin_activity($message, 'warning');
        }
    }
}
