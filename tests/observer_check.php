<?php
/**
 * The observer, driven through Zen Cart's real notifier and real PHPMailer
 * (both read from a rig checkout). preSend() builds the message, nothing is sent.
 *
 * observer_check.php [on|off|limit0|override|second|named]; the default runs them all.
 */

require __DIR__ . '/_bootstrap.php';

$mode = $argv[1] ?? '';
if ($mode === '') {
    foreach (['on', 'off', 'limit0', 'override', 'second', 'named'] as $m) {
        eb_child(__FILE__, $m);
    }
    eb_done('observer behaves in every set-up');
}

$site = PHP_VERSION_ID >= 80300 ? 'zc300' : 'zc200';
$ZC = 'F:/zclab/sites/' . $site;
if (!is_dir($ZC)) {
    echo "FAIL: this harness needs $ZC\n";
    exit(1);
}
define('IS_ADMIN_FLAG', false);
define('TABLE_CONFIGURATION', 'zen_configuration');
define('EMAIL_CUSTOMER_PWD_CHANGE_SUBJECT', 'Account password reset');
$settings = [
    'EMAIL_BCC_STATUS' => 'true', 'EMAIL_BCC_ADDRESSES' => 'owner@example.com',
    'EMAIL_BCC_ORDERS' => 'true', 'EMAIL_BCC_ORDER_STATUS' => 'false', 'EMAIL_BCC_WELCOME' => 'true',
    'EMAIL_BCC_DIRECT' => 'true', 'EMAIL_BCC_GIFTS' => 'false', 'EMAIL_BCC_OTHER' => 'true',
    'EMAIL_BCC_BULK_LIMIT' => '3', 'EMAIL_BCC_REJECTIONS' => '0',
];
if ($mode === 'off') {
    $settings['EMAIL_BCC_STATUS'] = 'false';
}
if ($mode === 'limit0') {
    $settings['EMAIL_BCC_BULK_LIMIT'] = '0';
}
if ($mode === 'override') {
    define('DEVELOPER_OVERRIDE_EMAIL_ADDRESS', 'dev@example.com');
}
if ($mode === 'second') {
    $settings['EMAIL_BCC_REJECTIONS'] = '2';
}
if ($mode === 'named') {
    $settings['EMAIL_BCC_ADDRESSES'] = 'Books &lt;books@example.com&gt;, "Ware House" <wh@example.com>; not-an-address, BOOKS@example.com';
}
foreach ($settings as $k => $v) {
    define($k, $v);
}
function zen_validate_email($email)
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

foreach (['traits/Singleton.php', 'traits/NotifierManager.php', 'traits/ObserverManager.php', 'EventDto.php'] as $f) {
    if (is_file("$ZC/includes/classes/$f")) {
        require_once "$ZC/includes/classes/$f";
    }
}
spl_autoload_register(static function ($class) use ($ZC) {
    $short = substr($class, (int)strrpos('\\' . $class, '\\'));
    foreach (["$ZC/includes/classes/traits/$short.php", "$ZC/includes/classes/$short.php"] as $file) {
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});
require_once "$ZC/includes/classes/class.base.php";
foreach (['Exception', 'PHPMailer', 'SMTP'] as $f) {
    require_once "$ZC/includes/classes/vendors/PHPMailer/src/$f.php";
}

$db = new EbDb();
$GLOBALS['db'] = $db;
require eb_plugin_dir() . '/catalog/includes/classes/observers/auto.email_bcc.php';
$observer = new zcObserverEmailBcc();

/** An add-on: records both notifiers and can edit the list. */
class EbAddOn extends base
{
    public $asked = [];
    public $sent = [];
    public $edit = null;

    public function __construct()
    {
        $this->attach($this, ['NOTIFY_EMAIL_BCC_ADDRESSES', 'NOTIFY_EMAIL_BCC_SENT']);
    }

    public function notify_email_bcc_addresses(&$class, $id, $context, &$addresses, &$mail)
    {
        $this->asked[] = $context;
        if ($this->edit !== null) {
            $addresses = ($this->edit)($context, $addresses, $mail);
        }
    }

    public function notify_email_bcc_sent(&$class, $id, $context, &$mail)
    {
        $this->sent[] = $context + ['is_mail' => $mail instanceof \PHPMailer\PHPMailer\PHPMailer];
    }
}
$addOn = new EbAddOn();
$notifier = new base();

/** The three notifiers exactly as zen_mail() fires them. Returns the BCC addresses. */
function send($type, $to = 'customer@example.net', $subject = 'Hello', $body = 'Body', $error = '')
{
    global $notifier;
    $format = 'HTML';
    $notifier->notify('NOTIFY_EMAIL_DETERMINING_EMAIL_FORMAT', $to, $format, $type);
    $mail = new \PHPMailer\PHPMailer\PHPMailer();
    $mail->setFrom('store@example.com', 'Store');
    $mail->addAddress($to, 'Customer');
    $mail->Subject = $subject;
    $mail->Body = $body;
    $notifier->notify('NOTIFY_EMAIL_READY_TO_SEND', [$mail], $mail);
    $GLOBALS['lastMail'] = $mail;
    if ($error === 'REJECT') {
        $error = $mail->getTranslations()['recipients_failed'] . "owner@example.com: 550 No such user\n";
    }
    $notifier->notify('NOTIFY_EMAIL_AFTER_SEND_WITH_ALL_PARAMS', ['Customer', $to, 'Store', 'store@example.com', $subject, $body, $body, $type, $error]);
    return array_column($mail->getBccAddresses(), 0);
}

$me = ['owner@example.com'];
echo "===== $mode, PHP " . PHP_VERSION . ", $site\n";

if ($mode === 'on') {
    section('what is copied');
    check('order confirmation: copied', send('checkout') === $me);
    check('the copy is not in To or in any other header the customer gets', strpos((static function () {
        $m = $GLOBALS['lastMail'];
        $m->Mailer = 'smtp';
        $m->preSend();
        return $m->getSentMIMEMessage();
    })(), 'owner@example.com') === false);
    check('order status: switched off, not copied', send('order_status') === []);
    check('welcome: copied', send('welcome') === $me);
    check('coupon: switched off, not copied', send('coupon') === [] && send('gv_send') === []);
    check('a type from another plugin: copied', send('some_plugin') === $me);
    check('the customer is the copy address: one email only', send('checkout', 'Owner@Example.com') === []);

    section('what is never copied');
    foreach (['password_forgotten', 'password_forgotten_admin', 'no_archive', 'cc_middle_digs'] as $t) {
        $before = count($addOn->asked);
        check("$t: not copied, and no add-on is asked", send($t) === [] && count($addOn->asked) === $before);
    }
    $before = count($addOn->asked);
    check('a password set by an admin (type default) is not copied', send('default', 'c@example.net', 'Account password reset', 'Your new password: abc') === []);
    check('an activation link in a welcome email is not copied', send('welcome', 'c@example.net', 'Welcome', 'https://x.example/index.php?main_page=admin_add_user_activate&amp;token=ab12') === []);
    check('a reset link is not copied', send('default', 'c@example.net', 'Reset', 'https://x.example/index.php?main_page=password_reset&reset_token=ab12') === []);
    check('nor is any add-on asked about them', count($addOn->asked) === $before);
    check('an ordinary mention of the word token is fine', send('checkout', 'c@example.net', 'Order', 'Arcade token x 5, a token = fun') === $me);
    foreach (['newsletters', 'product_notification', 'contact_us', 'ask_a_question', 'checkout_extra', 'order_status_extra', 'low_stock', 'paymentalert', 'admin_settings_changed'] as $t) {
        check("$t: not copied, but an add-on is asked", send($t) === [] && end($addOn->asked)['type'] === $t && end($addOn->asked)['setting'] === '');
    }

    section('the limit on one send to many');
    $made = 0;
    for ($i = 0; $i < 8; $i++) {
        $made += count(send('direct_email', "c$i@example.net"));
    }
    check('8 Send Email messages, limit 3: 3 copies', $made === 3);
    check('the add-on is told the limit was reached', end($addOn->asked)['limit_reached'] === true);
    $made = 0;
    for ($i = 0; $i < 8; $i++) {
        $made += count(send('checkout', "c$i@example.net"));
    }
    check('order confirmations have no limit', $made === 8);

    section('a PHPMailer that zen_mail() did not announce');
    $mail = new \PHPMailer\PHPMailer\PHPMailer();
    $mail->addAddress('x@example.net');
    $notifier->notify('NOTIFY_EMAIL_READY_TO_SEND', [$mail], $mail);
    check('is left alone', $mail->getBccAddresses() === []);

    section('what an add-on needs');
    $addOn->edit = static function ($c, $a) {
        return $c['type'] === 'newsletters' ? [['email' => 'sample@example.com', 'name' => 'Sample']] : $a;
    };
    check('an add-on can add an address to a type Free never copies', send('newsletters') === ['sample@example.com']);
    $addOn->edit = static function () {
        return [];
    };
    check('an add-on can empty the list', send('checkout') === []);
    check('the result is still reported, with the mail object to clone', end($addOn->sent)['addresses'] === [] && end($addOn->sent)['is_mail'] === true);
    $addOn->edit = null;
    send('checkout');
    $GLOBALS['lastMail']->isMail();
    $GLOBALS['lastMail']->preSend();
    check('with the PHP transport, PHPMailer hands sendmail a Bcc line, which sendmail removes as it delivers', (static function () {
        $build = new ReflectionMethod('PHPMailer\PHPMailer\PHPMailer', 'createHeader');
        return strpos($build->invoke($GLOBALS['lastMail']), 'Bcc: owner@example.com') !== false;
    })());
    $addOn->edit = static function () {
        return [];
    };
    send('checkout');
    $clone = clone $GLOBALS['lastMail'];
    $clone->clearAllRecipients();
    $clone->addAddress('separate@example.com');
    check('the clone can be readdressed and built', $clone->preSend() && array_column($GLOBALS['lastMail']->getToAddresses(), 0) === ['customer@example.net']);
    $addOn->edit = static function () {
        return [['email' => "bad\r\nBcc: x@example.com"], ['name' => 'no email'], ['email' => 'ok@example.com']];
    };
    check('a bad address from an add-on is dropped', send('checkout') === ['ok@example.com']);
    check('nothing was written to the database in all of this', $db->log === []);
}

if ($mode === 'on' || $mode === 'second') {
    $addOn->edit = null;
    section('refused copies');
    check('an unrelated error is not a refusal', send('checkout', 'c@example.net', 's', 'b', 'SMTP connect() failed.') === $me && $db->log === []);
    if ($mode === 'on') {
        send('checkout', 'notowner@example.com', 's', 'b', $GLOBALS['lastMail']->getTranslations()['recipients_failed'] . 'notowner@example.com: 550 No');
        check('a customer address that ends like the copy address is not a refusal', $db->log === []);
        send('checkout', 'c@example.net', 's', 'b', 'REJECT');
        check('first refusal: counted, reported', count($db->matching("'1'")) === 1 && end($addOn->sent)['rejected'] === $me);
        send('checkout');
        check('a clean send resets the count', count($db->matching("configuration_value = '0'")) === 1);
        $db->log = [];
        send('checkout', 'c@example.net', 's', 'b', 'REJECT');
        send('checkout', 'c@example.net', 's', 'b', 'REJECT');
        check('two more: still copying', send('order_status') === [] && $db->matching('EMAIL_BCC_STATUS') === []);
    }
    send('checkout', 'c@example.net', 's', 'b', 'REJECT');
    check('the third in a row switches copies off and names the address', count($db->matching("configuration_value = 'false', last_modified = now() WHERE configuration_key = 'EMAIL_BCC_STATUS'")) === 1
        && count($db->matching("configuration_value = 'owner@example.com', last_modified = now() WHERE configuration_key = 'EMAIL_BCC_PAUSED'")) === 1);
    check('and they stop at once, in the same request', send('checkout') === []);
}

if ($mode === 'off') {
    check('switched off: nothing copied, no add-on asked', send('checkout') === [] && $addOn->asked === []);
}
if ($mode === 'limit0') {
    $made = 0;
    for ($i = 0; $i < 30; $i++) {
        $made += count(send('direct_email', "c$i@example.net"));
    }
    check('limit 0: all 30 copied', $made === 30);
}
if ($mode === 'override') {
    check('a developer override address: no copy leaves', send('checkout') === [] && $addOn->asked === []);
}
if ($mode === 'named') {
    check('names, entities, both separators, a duplicate and a bad entry', send('checkout') === ['BOOKS@example.com', 'wh@example.com']);
    check('the name is kept without its quotes', $GLOBALS['lastMail']->getBccAddresses()[1][1] === 'Ware House');
}

eb_done("observer, $mode");
