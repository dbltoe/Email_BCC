<?php
/**
 * Email BCC -- the code behind both observers (storefront and admin).
 *
 * Zen Cart sends every email through zen_mail(), one recipient at a time, and
 * fires the same notifiers for each one on v2.0.0 through v3.0.0:
 *
 *   NOTIFY_EMAIL_DETERMINING_EMAIL_FORMAT    names the email type ($module)
 *   NOTIFY_EMAIL_READY_TO_SEND               hands over the finished PHPMailer
 *   NOTIFY_EMAIL_AFTER_SEND_WITH_ALL_PARAMS  reports the result
 *
 * The type isn't passed with the PHPMailer object, so it's kept from the first
 * notifier until the second.
 *
 * Emails that carry a password, a login code or a reset or activation link are
 * never copied. That check comes first, and no setting or add-on can undo it.
 *
 * Two notifiers of its own let an add-on choose addresses and see results;
 * README.md names them.
 *
 * @package  EmailBcc
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 */

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

if (!class_exists('EmailBccObserver', false)) {
    class EmailBccObserver extends base
    {
        /**
         * Email types that are always about logging in, or that core itself
         * refuses to archive.
         */
        const SECRET_TYPES = ['password_forgotten', 'password_forgotten_admin', 'no_archive', 'cc_middle_digs'];

        /**
         * Subjects of emails that carry a password under an ordinary type:
         * Admin > Customers > Reset Password sends the new one as 'default'.
         */
        const SECRET_SUBJECTS = ['EMAIL_CUSTOMER_PWD_CHANGE_SUBJECT'];

        /**
         * Email types that already go to the store or its developer, so a copy
         * would only be a duplicate. Types ending in _extra are the same.
         */
        const STORE_TYPES = [
            'contact_us', 'ask_a_question', 'low_stock', 'paymentalert', 'debug',
            'admin_settings_changed', 'xml_record',
        ];

        /**
         * Sent to a whole mailing list, one email per customer.
         */
        const NEWSLETTER_TYPES = ['newsletters', 'product_notification'];

        /**
         * Which setting switches each known type on. Any type not listed here
         * or above belongs to EMAIL_BCC_OTHER.
         */
        const TYPE_SETTINGS = [
            'checkout' => 'EMAIL_BCC_ORDERS',
            'order_status' => 'EMAIL_BCC_ORDER_STATUS',
            'welcome' => 'EMAIL_BCC_WELCOME',
            'direct_email' => 'EMAIL_BCC_DIRECT',
            'gv_mail' => 'EMAIL_BCC_GIFTS',
            'gv_send' => 'EMAIL_BCC_GIFTS',
            'gv_queue' => 'EMAIL_BCC_GIFTS',
            'coupon' => 'EMAIL_BCC_GIFTS',
        ];

        /**
         * Settings whose emails can go to many customers in one run. The
         * "Most Copies Per Send" limit applies to these.
         */
        const BULK_SETTINGS = ['EMAIL_BCC_DIRECT', 'EMAIL_BCC_GIFTS', 'EMAIL_BCC_OTHER'];

        /**
         * Rejections in a row before copies are paused.
         */
        const MAX_REJECTIONS = 3;

        /** @var string the type of the email being built */
        protected $type = '';

        /** @var array|null what was done to the email being sent */
        protected $current = null;

        /** @var array copies made so far in this request, by type */
        protected $copies = [];

        /** @var int|null rejections in a row, once this request has counted */
        protected $rejections = null;

        /** @var bool copies were paused during this request */
        protected $paused = false;

        public function __construct()
        {
            $this->attach($this, [
                'NOTIFY_EMAIL_DETERMINING_EMAIL_FORMAT',
                'NOTIFY_EMAIL_READY_TO_SEND',
                'NOTIFY_EMAIL_AFTER_SEND_WITH_ALL_PARAMS',
            ]);
        }

        /**
         * notify(id, $to_address, &$format, &$module)
         */
        public function notify_email_determining_email_format(&$class, $eventID, $toAddress, &$format, &$module)
        {
            $this->type = (string)$module;
            $this->current = null;
        }

        /**
         * notify(id, [$mail], &$mail)
         */
        public function notify_email_ready_to_send(&$class, $eventID, $params, &$mail)
        {
            $type = $this->type;
            $this->type = '';
            $this->current = null;

            if ($type === '' || $this->paused || self::setting('EMAIL_BCC_STATUS') !== 'true' || !is_object($mail)) {
                return;
            }
            // A developer's test address takes the place of every recipient; copies must not escape it.
            if (defined('DEVELOPER_OVERRIDE_EMAIL_ADDRESS') && DEVELOPER_OVERRIDE_EMAIL_ADDRESS !== '') {
                return;
            }
            if (self::isSecret($type, (string)$mail->Subject, $mail->Body . "\n" . $mail->AltBody)) {
                return;
            }

            $to = $mail->getToAddresses();
            $setting = self::settingFor($type);
            $isBulk = in_array($setting, self::BULK_SETTINGS, true);
            $limit = (int)self::setting('EMAIL_BCC_BULK_LIMIT', '10');
            $limitReached = ($isBulk && $limit > 0 && ($this->copies[$type] ?? 0) >= $limit);

            $addresses = [];
            if ($setting !== '' && self::setting($setting) === 'true' && !$limitReached) {
                $addresses = self::parseAddresses(self::setting('EMAIL_BCC_ADDRESSES'));
            }

            $context = [
                'type' => $type,
                'setting' => $setting,
                'to' => $to[0][0] ?? '',
                'to_name' => $to[0][1] ?? '',
                'subject' => (string)$mail->Subject,
                'limit_reached' => $limitReached,
            ];
            // An add-on may add to, change or empty the list of addresses.
            $this->notify('NOTIFY_EMAIL_BCC_ADDRESSES', $context, $addresses, $mail);

            $added = [];
            foreach ((array)$addresses as $address) {
                $email = trim((string)($address['email'] ?? ''));
                // addBCC() itself refuses an address that is already a recipient.
                if ($email !== '' && zen_validate_email($email) && $mail->addBCC($email, (string)($address['name'] ?? ''))) {
                    $added[] = $email;
                }
            }
            if ($added !== []) {
                $this->copies[$type] = ($this->copies[$type] ?? 0) + 1;
            }

            $this->current = ['context' => $context, 'added' => $added, 'mail' => $mail];
        }

        /**
         * notify(id, [to_name, to, from_name, from, subject, html, text, module, error])
         */
        public function notify_email_after_send_with_all_params(&$class, $eventID, $params)
        {
            if ($this->current === null) {
                return;
            }
            $sent = $this->current;
            $this->current = null;

            $error = trim((string)($params[8] ?? ''));
            $rejected = self::rejectedAddresses($sent['added'], $error, $sent['mail']);
            if ($sent['added'] !== []) {
                $this->countRejection($rejected, $error);
            }

            $context = $sent['context'];
            $context['addresses'] = $sent['added'];
            $context['rejected'] = $rejected;
            $context['error'] = $error;
            $mail = $sent['mail'];
            $this->notify('NOTIFY_EMAIL_BCC_SENT', $context, $mail);
        }

        /**
         * Does this email carry a password, a login code, or a link that logs
         * someone in or resets their password?
         *
         * @param string $type
         * @param string $subject
         * @param string $body HTML and plain text together
         * @return bool
         */
        public static function isSecret($type, $subject, $body)
        {
            if (in_array($type, self::SECRET_TYPES, true)) {
                return true;
            }
            foreach (self::SECRET_SUBJECTS as $constant) {
                if (defined($constant) && trim((string)constant($constant)) === trim($subject)) {
                    return true;
                }
            }
            // Reset and activation links carry a token: ...&token=, ...&reset_token=
            return preg_match('~[?&;/][a-z_]*token[=/]~i', $body) === 1;
        }

        /**
         * The setting that switches a type on, or '' for a type this plugin
         * never copies by itself.
         *
         * @param string $type
         * @return string
         */
        public static function settingFor($type)
        {
            if (isset(self::TYPE_SETTINGS[$type])) {
                return self::TYPE_SETTINGS[$type];
            }
            if (substr($type, -6) === '_extra'
                || in_array($type, self::STORE_TYPES, true)
                || in_array($type, self::NEWSLETTER_TYPES, true)) {
                return '';
            }
            return 'EMAIL_BCC_OTHER';
        }

        /**
         * "a@example.com, Name <b@example.com>" as [['email' => , 'name' => ], ...].
         *
         * @param string $list
         * @return array
         */
        public static function parseAddresses($list)
        {
            // An admin form may have stored < and > as entities.
            $list = html_entity_decode((string)$list, ENT_QUOTES, 'UTF-8');
            $found = [];
            foreach (preg_split('~[,;\r\n]+~', $list) as $entry) {
                $entry = trim($entry);
                if ($entry === '') {
                    continue;
                }
                $name = '';
                $email = $entry;
                if (preg_match('~^([^<]*)<([^>]*)>$~', $entry, $m) === 1) {
                    $name = trim($m[1], " \t\"'");
                    $email = trim($m[2]);
                }
                if (zen_validate_email($email)) {
                    $found[strtolower($email)] = ['email' => $email, 'name' => $name];
                }
            }
            return array_values($found);
        }

        /**
         * The copied addresses the mail server refused. PHPMailer lists refused
         * recipients as "address: reason" after its recipients_failed text; the
         * email itself has gone to everyone else.
         *
         * @param array $added
         * @param string $error
         * @param object $mail PHPMailer
         * @return array
         */
        public static function rejectedAddresses(array $added, $error, $mail)
        {
            if ($added === [] || $error === '') {
                return [];
            }
            $texts = $mail->getTranslations();
            $marker = (string)($texts['recipients_failed'] ?? '');
            if ($marker === '' || strpos($error, $marker) === false) {
                return [];
            }
            $rejected = [];
            foreach ($added as $email) {
                if (preg_match('~(?<![a-z0-9._%+\-])' . preg_quote($email, '~') . ': ~i', $error) === 1) {
                    $rejected[] = $email;
                }
            }
            return $rejected;
        }

        /**
         * Count rejections in a row and pause at the limit. A refused copy
         * makes core show the customer a "failed" message although their own
         * email went out, so a dead address can't be left in place.
         *
         * @param array $rejected
         * @param string $error
         * @return void
         */
        protected function countRejection(array $rejected, $error)
        {
            $count = $this->rejections ?? (int)self::setting('EMAIL_BCC_REJECTIONS', '0');
            if ($rejected === []) {
                // Any other error says nothing about the copy address, so only a clean send resets the count.
                if ($error === '' && $count > 0) {
                    $this->rejections = 0;
                    self::store('EMAIL_BCC_REJECTIONS', '0');
                }
                return;
            }

            $count++;
            if ($count < self::MAX_REJECTIONS) {
                $this->rejections = $count;
                self::store('EMAIL_BCC_REJECTIONS', (string)$count);
                return;
            }

            $this->rejections = 0;
            $this->paused = true;
            self::store('EMAIL_BCC_REJECTIONS', '0');
            self::store('EMAIL_BCC_STATUS', 'false');
            self::store('EMAIL_BCC_PAUSED', implode(', ', $rejected));
        }

        /**
         * @param string $key
         * @param string $default
         * @return string
         */
        protected static function setting($key, $default = '')
        {
            return defined($key) ? (string)constant($key) : $default;
        }

        /**
         * @param string $key
         * @param string $value
         * @return void
         */
        protected static function store($key, $value)
        {
            global $db;
            $db->Execute(
                "UPDATE " . TABLE_CONFIGURATION . "
                    SET configuration_value = '" . $db->prepare_input($value) . "',
                        last_modified = now()
                  WHERE configuration_key = '" . $db->prepare_input($key) . "'
                  LIMIT 1"
            );
        }
    }
}
