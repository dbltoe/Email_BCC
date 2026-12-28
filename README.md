# Email BCC

Version 1.0.0 · Zen Cart 2.0.0 through 3.0.0 · PHP 8.0 through 8.5 · GPL v2 · by myZenCartZone.com (dbltoe)

Email BCC sends a blind copy of your store's outgoing emails to any address you choose. You see exactly what your customers receive, and they never see that a copy was made. No Zen Cart file is changed.

## What it copies

You switch each kind of email on or off by itself.

| Setting | Emails it covers | At first |
| --- | --- | --- |
| **Copy Order Confirmations?** | The confirmation sent after checkout | On |
| **Copy Order Status Updates?** | The email sent when you update an order and notify the customer | On |
| **Copy Welcome Emails?** | The email sent after a customer creates an account | Off |
| **Copy Admin Send Email?** | Emails written on the admin's Send Email page | Off |
| **Copy Gift Certificates And Coupons?** | Gift certificates and coupons, which contain codes that can be spent | Off |
| **Copy All Other Emails?** | Any other email to a customer, including those sent by other plugins | Off |

## What it never copies

- Emails with a password or a login code: password resets, a password you set for a customer, and admin login codes.
- Emails with a password reset or account activation link.
- Newsletters and product notifications.
- Emails that already go to you, such as Contact Us, Ask a Question, low stock notices and Zen Cart's own "extra" copies.

No setting changes this list.

The plugin recognizes password and login emails by their type, their subject and the links in them. It can't recognize a password that another plugin puts in an ordinary email. If you use a plugin that emails passwords, look at what it sends before you turn on **Copy Welcome Emails?** or **Copy All Other Emails?**

## Installing

1. Back up your store and its database.
2. Upload the `zc_plugins` folder from the download into your store's main folder.
3. In your admin, go to **Modules > Plugin Manager**, choose **Email BCC** and click **Install**.
4. Go to **Configuration > Email BCC** and enter an address in **Send Copies To:**. Nothing is copied until you do.

Once it's installed, a superuser can open this guide from the **ReadMe** button in Plugin Manager.

## Other settings

- **Send Copies?** is the main switch. Set it to false to stop every copy and keep your settings.
- **Send Copies To:** takes one or more plain email addresses, separated by commas.
- **Most Copies Per Send:** limits the copies when one email goes to many customers at once. It applies to Send Email, gift certificates, coupons and other plugins' emails. The customers still get theirs. It starts at 10; 0 means no limit.

## Checking that it works

1. Set **Copy Admin Send Email?** to true.
2. On the admin's Send Email page, write to a customer account whose address isn't the one that gets the copies.
3. Look for the copy, and check the spam folder too.

If the copy address is the same as the customer's, only one email arrives.

## Getting two copies of an order

Zen Cart has its own **Send Copy of Order Confirmation Emails To** setting under **Configuration > Email Options**. That one is a separate email with extra details for the store. If both use the same address, you'll get both. Keep the one you prefer and clear or switch off the other.

## If copies stop

If your mail server refuses the copy address three times in a row, the plugin sets **Send Copies?** to false. It then shows a notice on the admin home page and the Configuration pages. Customers still get their emails.

Why it stops: when a server refuses any recipient, Zen Cart reports the whole email as failed. A customer could see that message after checkout even though their own email was sent.

Correct the address, then set **Send Copies?** back to true. The notice goes away.

This works when your server refuses the address while Zen Cart is sending, which is the usual case with SMTP. If the refusal comes back later as a bounce message, the plugin can't see it.

## Customer privacy

The copies hold customers' names, addresses and order details. Send them only to people who need them, over an account you control, and delete them when you no longer need them. If your privacy notice says who receives customer information, make sure it still fits.

## Uninstalling

In **Modules > Plugin Manager**, choose **Email BCC** and click **Uninstall**. Its settings are removed and there's nothing else to undo.

## For developers

The plugin sends two notifiers of its own.

- `NOTIFY_EMAIL_BCC_ADDRESSES` comes before a copy is added. An observer can add to, change or empty the list of addresses.
- `NOTIFY_EMAIL_BCC_SENT` comes after the email is sent, with the addresses used and any that were refused.

Neither is sent for an email on the never-copied list because of a password, code or link.

## Support

Questions and problem reports go to the plugin's support thread on the Zen Cart forum: https://www.zen-cart.com/threads/207598?page=1#post-1348612

No warranty or guarantee is given or implied. Always make a backup before you add or change a plugin.

## Donations

This plugin is free. If it has saved you time or money, a donation is always welcome.

- Donate to JEANDRET, who maintains this plugin: https://myzencartzone.com/index.php?main_page=page&id=215
- Donate to Zen Cart, the free, open-source software this plugin runs on: https://www.zen-cart.com/donate

## Changelog

See `changelog.txt`. Version 1.0.0 is the first version.

## License

Email BCC is free software under the GNU General Public License, version 2 (https://www.gnu.org/licenses/old-licenses/gpl-2.0.html); the full text is in `LICENSE`. Copyright © 2026 myZenCartZone.com (dbltoe).
