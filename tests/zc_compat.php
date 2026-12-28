<?php
/** What the plugin leans on, checked in every rig checkout and in the v2.0.0 tag. Read-only. */

require __DIR__ . '/_bootstrap.php';

$LAB = 'F:/zclab/sites';
$read = [];
foreach (['zc200', 'zc202', 'zc210', 'zc211', 'zc222', 'zc223', 'zc230', 'zc300'] as $s) {
    $read[$s] = static function ($f) use ($LAB, $s) {
        return is_file("$LAB/$s/$f") ? file_get_contents("$LAB/$s/$f") : '';
    };
}
$read['tag v2.0.0'] = static function ($f) use ($LAB) {
    return (string)shell_exec('git -C ' . escapeshellarg("$LAB/zc200") . ' show v2.0.0:' . $f . ' 2>&1');
};

foreach ($read as $name => $get) {
    section($name);
    $mail = $get('includes/classes/Email.php') ?: $get('includes/functions/functions_email.php');
    if (strpos($mail, 'NOTIFY_EMAIL_READY_TO_SEND') === false) {
        $mail = $get('includes/functions/functions_email.php');
    }
    $format = strpos($mail, "notify('NOTIFY_EMAIL_DETERMINING_EMAIL_FORMAT', \$to_email_address, \$customers_email_format, \$module);");
    $new = strpos($mail, '$mail = new PHPMailer();');
    check('the type is announced before the mailer is made', $format !== false && $new !== false && $format < $new);
    $ready = strpos($mail, "notify('NOTIFY_EMAIL_READY_TO_SEND', [\$mail], \$mail);");
    check('the mailer is handed over just before send()', $ready !== false && $ready < strpos($mail, '$success = $mail->send();'));
    check('the result carries the error as item 8', strpos($mail, "notify('NOTIFY_EMAIL_AFTER_SEND_WITH_ALL_PARAMS', [\$to_name, \$to_email_address, \$from_email_name, \$from_email_address, \$email_subject, \$email_html, \$text, \$module, \$ErrorInfo]);") !== false);
    check('the addresses\' validation rule exists', strpos($get('admin/includes/classes/configurationValidation.php'), 'function sanitizeEmailNullOK') !== false);
    check('an admin password change uses the subject we block', strpos($get('admin/customers.php'), 'EMAIL_CUSTOMER_PWD_CHANGE_SUBJECT') !== false);
    check('add-ons: the order number is announced for order emails', strpos($get('includes/classes/order.php'), "notify('NOTIFY_ORDER_INVOICE_CONTENT_READY_TO_SEND', ['zf_insert_id' => \$zf_insert_id") !== false);
    check('add-ons: and for status updates', strpos($get('includes/functions/functions_osh_update.php'), 'ZEN_UPDATE_ORDERS_HISTORY_STATUS_VALUES') !== false);
}

section('source');
$code = implode("\n", array_filter(eb_sources(), static function ($k) {
    return substr($k, -4) === '.php';
}, ARRAY_FILTER_USE_KEY));
check('no zen_config() (3.0.0 only) and no newer installer helpers', preg_match('~\bzen_config\s*\(|\$this->(addConfigurationKey|getOrCreateConfigGroupId|deleteConfigurationKeys)~', $code) === 0);
check('nothing newer than PHP 8.0', preg_match('~\b(readonly|enum)\s+\w|:\s*never\b~', preg_replace('~/\*.*?\*/|//[^\n]*|\'[^\']*\'~s', '', $code)) === 0);
eb_done('compatible with every declared release');
