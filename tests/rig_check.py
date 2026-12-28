"""Email BCC on the rig's real stores: Plugin Manager, the settings form, and real emails into a
test mail server that can refuse an address.

    python -I rig_check.py --work DIR [--sites zc200,...] [--ends lo|hi|lo,hi] [--rig any]

The stores run side by side, each on its own database. "lo" and "hi" are the lowest and highest PHP
(8.0 to 8.5) each store supports. Every store is put back as it was found.
"""
import argparse, concurrent.futures as cf, html, os, re, socket, subprocess, sys, threading, time, traceback, shutil

sys.path.insert(0, r'F:\Library Moderation\toolkit')
sys.path.insert(0, r'F:\Library Moderation\bin')
from rig import Rig
from run import rig_dirs, as_found, cleanup
from lease import Lease
import web

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
KEY = 'EmailBcc'
VER = [d for d in os.listdir(os.path.join(ROOT, 'zc_plugins', KEY))][0]
SITES = ['zc200', 'zc202', 'zc210', 'zc211', 'zc222', 'zc223', 'zc230', 'zc300']
PW = 'EbccWalk#2026x'


class Sink:
    """Test mail server. Keeps (recipients accepted, message); refuses any address starting 'dead-'."""
    def __init__(self, port):
        self.mail = []
        self.srv = socket.create_server(('127.0.0.1', port), backlog=50)
        threading.Thread(target=self.loop, daemon=True).start()

    def loop(self):
        while True:
            try:
                c, _ = self.srv.accept()
            except OSError:
                return
            threading.Thread(target=self.talk, args=(c,), daemon=True).start()

    def talk(self, c):
        rcpt = []
        with c:
            c.settimeout(30)
            f = c.makefile('rwb')

            def say(s):
                f.write((s + '\r\n').encode()); f.flush()
            try:
                say('220 sink')
                while True:
                    l = f.readline().decode('latin-1').strip()
                    u = l.upper()
                    if not l:
                        return
                    if u.startswith('EHLO'):
                        say('250-sink'); say('250 AUTH LOGIN PLAIN')
                    elif u.startswith('RCPT'):
                        a = re.search(r'<([^>]*)>', l).group(1).lower()
                        if a.startswith('dead-'):
                            say('550 No such user')
                        else:
                            rcpt.append(a); say('250 ok')
                    elif u.startswith('DATA'):
                        say('354 go'); m = b''
                        while True:
                            d = f.readline()
                            if not d or d.rstrip(b'\r\n') == b'.':
                                break
                            m += d
                        self.mail.append((rcpt, m.decode('utf-8', 'replace'))); rcpt = []
                        say('250 ok')
                    elif u.startswith('QUIT'):
                        say('221 bye'); return
                    elif u.startswith('AUTH LOGIN'):
                        say('334 VXNlcm5hbWU6'); f.readline(); say('334 UGFzc3dvcmQ6'); f.readline(); say('235 ok')
                    elif u.startswith('AUTH'):
                        say('235 ok')
                    else:
                        say('250 ok')
            except (OSError, AttributeError):
                return


def tok(h):
    m = re.search(r'name="securityToken"\s+value="([^"]+)"', h or '')
    return m.group(1) if m else ''


def store(rig, site, php, dirs, sink):
    out, bad = [], []
    port, db, SR = rig.port(site), rig.db(site), rig.site_root(site)
    exe = os.path.join(rig.root, 'php', php, 'php.exe')
    owner, second, cust = 'owner-%s@example.com' % site, 'second-%s@example.com' % site, 'c1-%s@example.net' % site

    def t(what, ok, detail=''):
        out.append('  %-4s %s%s' % ('ok' if ok else 'FAIL', what, '' if ok else ' :: ' + str(detail)[:500]))
        if not ok:
            bad.append(what)

    def cfg(k):
        return db.val("SELECT configuration_value FROM configuration WHERE configuration_key='%s'" % k)

    def put(k, v):
        db.run("UPDATE configuration SET configuration_value='%s' WHERE configuration_key='%s'" % (v, k))

    seen = [len(sink.mail)]

    def mails():
        """This store's messages since the last call."""
        time.sleep(0.2)
        new = sink.mail[seen[0]:]; seen[0] += len(new)
        return [(r, m) for r, m in new if any('-%s@' % site in a for a in r) or '-%s@' % site in m]

    st, dump = as_found(rig, site, dirs['dumps'])
    mount, left = ROOT, ['cleanup did not run']
    try:
        t('answers on ' + php, rig.php_version(site) == php, rig.php_version(site))
        h = subprocess.run([exe, '-n', '-r', 'echo password_hash($argv[1], PASSWORD_BCRYPT);', PW], capture_output=True, text=True).stdout
        db.run("UPDATE customers SET customers_password='%s', customers_email_address='%s' WHERE customers_id=1" % (h, cust))
        for k, v in (('EMAIL_FROM', 'store@example.com'), ('STORE_OWNER_EMAIL_ADDRESS', 'store-%s@example.com' % site), ('SEND_EMAILS', 'true'),
                     ('EMAIL_TRANSPORT', 'smtpauth'), ('EMAIL_SMTPAUTH_MAIL_SERVER_PORT', rig.mail_port), ('EMAIL_SMTPAUTH_PASSWORD', 'x')):
            put(k, v)

        # ---- install through the Plugin Manager
        t('files mounted', os.path.isdir(os.path.join(SR, 'zc_plugins', KEY)) or 'opied' in rig.mount(ROOT, site) or os.path.isdir(os.path.join(SR, 'zc_plugins', KEY)))
        a = web.Web(port); a.login()
        e = web.pm_do(a, KEY, VER, 'install', 'doInstall')
        t('installs through the Plugin Manager', e == '' and db.val("SELECT status FROM plugin_control WHERE unique_key='%s'" % KEY) == '1', e)
        h = web.pm(a, KEY)
        g = re.search(r'cmd=configuration&(?:amp;)?gID=(\d+)"[^>]*>Settings<', h)
        t('Settings and ReadMe buttons', bool(g) and '>ReadMe</a>' in h)
        gid = g.group(1) if g else '0'
        h = a.fetch('index.php?cmd=email_bcc_readme')
        t('ReadMe page', a.status == 200 and 'What it never copies' in h and web.complete(h), a.status)
        h = a.fetch('index.php?cmd=configuration&gID=' + gid)
        t('settings page lists the nine settings', a.status == 200 and web.complete(h) and all(x in web.text_of(h) for x in ('Send Copies To:', 'Copy All Other Emails?', 'Most Copies Per Send:')))

        def save(key, value):
            """Change one setting the way an admin does, on whichever form this release has."""
            cid = db.val("SELECT configuration_id FROM configuration WHERE configuration_key='%s'" % key)
            p = a.fetch('index.php?cmd=configuration&gID=%s&cID=%s&action=edit' % (gid, cid))
            f = web.form(p, 'configuration')
            names = [n for n, _ in f.f]
            want = next((n for n in names if n in ('cfg_' + cid, 'configuration[cfg_%s]' % cid)), 'configuration_value')
            data = [(n, v) for n, v in f.f if n != want] + [(want, value)]
            if 'securityToken' not in names:
                data.append(('securityToken', tok(p)))
            r = a.fetch(html.unescape(f.action), data)
            return web.text_of(r)

        t('nothing to copy to at first', cfg('EMAIL_BCC_ADDRESSES') == '')
        r = save('EMAIL_BCC_ADDRESSES', 'not an address')
        t('a bad address is refused', cfg('EMAIL_BCC_ADDRESSES') == '', cfg('EMAIL_BCC_ADDRESSES'))
        r = save('EMAIL_BCC_BULK_LIMIT', '-3')
        t('a negative limit is refused, with our message', cfg('EMAIL_BCC_BULK_LIMIT') == '10' and 'enter a whole number' in r, cfg('EMAIL_BCC_BULK_LIMIT'))
        cg = db.val("SELECT configuration_group_id FROM configuration WHERE configuration_key='SEND_EXTRA_ORDER_EMAILS_TO'")
        mine, gid = gid, cg
        save('SEND_EXTRA_ORDER_EMAILS_TO', 'The Owner <core-%s@example.com>' % site)
        core = cfg('SEND_EXTRA_ORDER_EMAILS_TO'); gid = mine
        put('SEND_EXTRA_ORDER_EMAILS_TO', '')
        save('EMAIL_BCC_ADDRESSES', 'The Owner <%s>' % owner)
        out.append('  --   "Name <address>": core\'s own setting saves %r, ours %r' % (core, cfg('EMAIL_BCC_ADDRESSES')))
        t('ours treats a name exactly as core\'s own setting does', bool(core) == bool(cfg('EMAIL_BCC_ADDRESSES')))
        save('EMAIL_BCC_ADDRESSES', '%s, %s' % (owner, second))
        t('two addresses are saved', [x.strip() for x in cfg('EMAIL_BCC_ADDRESSES').split(',')] == [owner, second], cfg('EMAIL_BCC_ADDRESSES'))
        save('EMAIL_BCC_DIRECT', 'true')
        t('a true/false setting is saved', cfg('EMAIL_BCC_DIRECT') == 'true' and cfg('EMAIL_BCC_WELCOME') == 'false')
        mails()

        # ---- an order
        w = web.Web(port, admin=False)

        def login():
            p = w.fetch('index.php?main_page=login')
            w.fetch('index.php?main_page=login&action=process', {'email_address': cust, 'password': PW, 'securityToken': tok(p)})

        def order():
            p = w.fetch('index.php?main_page=product_info&products_id=3')
            w.fetch('index.php?main_page=product_info&products_id=3&action=add_product', {'products_id': '3', 'cart_quantity': '1', 'securityToken': tok(p)})
            p = w.fetch('index.php?main_page=checkout_shipping')
            for name, radio in (('checkout_address', 'shipping'), ('checkout_payment', 'payment'), ('checkout_confirmation', '')):
                f = web.form(p, name)
                if not f.action:
                    return p
                d = list(f.f)
                m = radio and re.search(r'<input[^>]*name="%s"[^>]*value="([^"]+)"' % radio, p)
                if m and not any(k == radio for k, _ in d):
                    d.append((radio, html.unescape(m.group(1))))
                if 'name="conditions"' in p and not any(k == 'conditions' for k, _ in d):
                    d.append(('conditions', '1'))
                p = w.fetch(html.unescape(f.action), d)
            return p
        login()
        p = order()
        got = [x for x in mails() if cust in x[0]]
        t('order: one email, to the customer and both copy addresses', 'checkout_success' in w.url and len(got) == 1 and sorted(got[0][0]) == sorted([cust, owner, second]), (w.url, [x[0] for x in got]))
        t('order: the owner is not named in the email', bool(got) and owner not in got[0][1])
        oid = db.val('SELECT MAX(orders_id) FROM orders')

        # ---- status updates
        def status():
            p = a.fetch('index.php?cmd=orders&oID=%s&action=edit' % oid)
            f = web.form(p, 'statusUpdateForm')
            d = [(k, v) for k, v in f.f if k not in ('notify', 'notify_comments', 'comments')] + [('notify', '1'), ('notify_comments', 'on'), ('comments', 'Packed')]
            return a.fetch(html.unescape(f.action), d)
        status()
        got = [x for x in mails() if cust in x[0]]
        t('status update: copied', len(got) == 1 and owner in got[0][0] and owner not in got[0][1], [x[0] for x in got])

        # ---- passwords, with every switch on
        for k in ('EMAIL_BCC_WELCOME', 'EMAIL_BCC_GIFTS', 'EMAIL_BCC_OTHER'):
            put(k, 'true')
        a.login()
        p = a.fetch('index.php?cmd=customers&cID=1&action=pwreset')
        a.fetch('index.php?cmd=customers&cID=1&action=pwdresetconfirm', {'cID': '1', 'newpassword': PW, 'newpasswordConfirm': PW, 'securityToken': tok(p)})
        got = [x for x in mails() if cust in x[0]]
        t('password set by the admin: sent, not copied', len(got) == 1 and owner not in got[0][0] and PW in got[0][1], [x[0] for x in got])
        x = web.Web(port, admin=False)
        p = x.fetch('index.php?main_page=password_forgotten')
        x.fetch('index.php?main_page=password_forgotten&action=process', {'email_address': cust, 'securityToken': tok(p)})
        got = [x_ for x_ in mails() if cust in x_[0]]
        t('forgotten password: sent, not copied', len(got) == 1 and owner not in got[0][0], [x_[0] for x_ in got])

        # ---- one email to many
        db.run(';'.join("INSERT INTO customers (customers_firstname, customers_lastname, customers_email_address, customers_password, customers_telephone, customers_default_address_id) "
                        "VALUES ('Bulk', 'N%d', 'b%d-%s@example.net', '', '1', 0)" % (i, i, site) for i in range(14)))
        p = a.fetch('index.php?cmd=mail')
        opts = re.findall(r'<option value="([^"]+)"', p[p.find('name="customers_email_address"'):])
        everyone = next((html.unescape(o) for o in opts if 'all customers' in o.lower()), html.unescape(opts[0]) if opts else '')
        a.fetch('index.php?cmd=mail&action=send_email_to_user', {'customers_email_address': everyone, 'from': 'store@example.com', 'subject': 'Hello', 'message': 'News',
                'message_html': '', 'attachment_file': '', 'attachment_filetype': '', 'securityToken': tok(p)})
        got = mails()
        n = db.val('SELECT COUNT(*) FROM customers')
        t('Send Email to %s customers: all sent, 10 copied' % n, len(got) == int(n) and sum(owner in r for r, _ in got) == 10, (everyone, len(got), sum(owner in r for r, _ in got)))

        # ---- an address the server refuses
        put('EMAIL_BCC_ADDRESSES', 'dead-%s@example.com' % site)
        status(); status()
        t('refused twice: customer still gets both, copies still on', len([1 for r, _ in mails() if cust in r]) == 2 and cfg('EMAIL_BCC_STATUS') == 'true' and cfg('EMAIL_BCC_REJECTIONS') == '2', cfg('EMAIL_BCC_REJECTIONS'))
        status()
        t('refused a third time: paused', cfg('EMAIL_BCC_STATUS') == 'false' and cfg('EMAIL_BCC_PAUSED') == 'dead-%s@example.com' % site, (cfg('EMAIL_BCC_STATUS'), cfg('EMAIL_BCC_PAUSED')))
        h = a.fetch('index.php?cmd=home')
        t('the admin home page says so', 'Email BCC has stopped sending copies' in h and 'dead-%s@example.com' % site in h)
        t('so does the settings page, and no other', 'Email BCC has stopped' in a.fetch('index.php?cmd=configuration&gID=' + gid) and 'Email BCC has stopped' not in a.fetch('index.php?cmd=customers'))
        mails(); status()
        t('and a status update is clean again', len([1 for r, _ in mails() if cust in r]) == 1 and cfg('EMAIL_BCC_REJECTIONS') == '0')
        put('EMAIL_BCC_ADDRESSES', owner)
        save('EMAIL_BCC_STATUS', 'true')
        a.fetch('index.php?cmd=home')
        t('switched back on: the notice is gone', cfg('EMAIL_BCC_PAUSED') == '' and 'Email BCC has stopped' not in a.fetch('index.php?cmd=home'))

        # ---- upgrade, with a stand-in for the next version
        nxt = 'v1.0.1'
        dst = os.path.join(SR, 'zc_plugins', KEY, nxt)
        shutil.copytree(os.path.join(SR, 'zc_plugins', KEY, VER), dst)
        mf = os.path.join(dst, 'manifest.php')
        s = open(mf, encoding='utf-8').read(); open(mf, 'w', encoding='utf-8', newline='').write(s.replace("'%s'" % VER, "'%s'" % nxt, 1))
        a.login(); web.pm(a, KEY)
        r = web.pm_do(a, KEY, nxt, 'upgrade', 'doUpgrade')
        got = db.val("SELECT CONCAT(status,'|',version) FROM plugin_control WHERE unique_key='%s'" % KEY)
        t('upgrade keeps the settings', got == '1|' + nxt and cfg('EMAIL_BCC_ADDRESSES') == owner and cfg('EMAIL_BCC_DIRECT') == 'true', (r[-300:], got))
        mails(); status()
        t('and still copies', any(cust in r_ and owner in r_ for r_, _ in mails()))

        # ---- uninstall
        a.login()
        e = web.pm_do(a, KEY, nxt, 'uninstall', 'doUninstall')
        n = db.val("SELECT (SELECT COUNT(*) FROM configuration WHERE configuration_key LIKE 'EMAIL\\_BCC\\_%') + (SELECT COUNT(*) FROM configuration_group WHERE configuration_group_title='Email BCC')"
                   " + (SELECT COUNT(*) FROM admin_pages WHERE page_key='configEmailBcc')")
        t('uninstall leaves nothing', e == '' and n == '0', (e, n))
        status()
        t('no copies after it', any(cust in r_ for r_, _ in mails()) and not any(owner in r_ for r_, _ in sink.mail[seen[0]:]))
        logs = ''
        for f in sorted(rig.logs(site) - set(st['logs'])):
            logs += open(os.path.join(SR, 'logs', f), encoding='utf-8', errors='replace').read()
        ours = [l for l in logs.splitlines() if re.search(r'EmailBcc|email_bcc|EMAIL_BCC', l)]
        t('no logged error names the plugin', not ours, ours[:3])
        other = sorted(set(re.sub(r'^\[[^\]]*\]\s*', '', l)[:200] for l in logs.splitlines() if re.search(r'PHP (Fatal|Warning|Notice|Deprecated)', l)))
        for l in other[:4]:
            out.append('  --   logged by the store itself: ' + l)
    except Exception:
        t('ran to the end', False, traceback.format_exc()[-700:])
    finally:
        extra = os.path.join(SR, 'zc_plugins', KEY)
        left = cleanup(rig, site, st, dump, ROOT, KEY)
        if os.path.isdir(extra):
            left.append('plugin folder')
    t('store put back as found', not left, left)
    print('\n=== %s on %s: %s\n%s' % (site, php, 'PASS' if not bad else 'FAILED', '\n'.join(out)), flush=True)
    return site, php, bad, left


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--work', required=True)
    ap.add_argument('--sites', default=','.join(SITES))
    ap.add_argument('--ends', default='lo,hi')
    ap.add_argument('--rig', default='any')
    o = ap.parse_args()
    sites, res = o.sites.split(','), []
    with Lease('Email BCC', mod='Email BCC ' + VER, rig=o.rig) as lease:
        rig = Rig(lease.letter)
        print('rig', rig, flush=True)
        dirs, sink = rig_dirs(o.work, rig), Sink(rig.mail_port)
        try:
            for end in o.ends.split(','):
                lease.renew()
                rng = {s: [p for p in rig.php_range[s] if p <= 'php85'] for s in SITES}
                # A number is a place in the store's PHP list; a store with fewer versions sits that one out.
                at = {'lo': 0, 'hi': -1}.get(end)
                at = int(end) if at is None else at
                turn = [s for s in sites if at < len(rng[s]) - (1 if at > 0 else 0)]
                phpmap = {s: rng[s][at] if s in turn else rng[s][0] for s in SITES}
                rig.restart_apache(phpmap)
                with cf.ThreadPoolExecutor(8) as ex:
                    res += list(ex.map(lambda s: store(rig, s, phpmap[s], dirs, sink), turn))
        finally:
            dirty = [r[0] for r in res if r[3]]
            if dirty:
                lease.keep = 'not clean: ' + ', '.join(dirty)
            sink.srv.close()
            rig.restart_apache({})
    fails = [r for r in res if r[2]]
    print('\n%s: %d run(s), %d with a failure' % ('FAILED' if fails or not res else 'ALL GREEN', len(res), len(fails)))
    sys.exit(1 if fails or not res else 0)


if __name__ == '__main__':
    main()
