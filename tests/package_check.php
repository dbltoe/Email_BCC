<?php
/** Manifest, README, admin ReadMe page, wording, security scan. */

require __DIR__ . '/_bootstrap.php';

$dir = eb_plugin_dir();
$version = basename($dir);
$src = eb_sources();
$php = array_filter($src, static function ($k) {
    return substr($k, -4) === '.php';
}, ARRAY_FILTER_USE_KEY);
$allPhp = implode("\n", $php);

section('manifest');
$m = require $dir . '/manifest.php';
check('version matches the folder and the changelog', $m['pluginVersion'] === $version && preg_match('~^(v[\d.]+)  \d{4}-\d\d-\d\d$~m', $src['changelog.txt'], $c) === 1 && $c[1] === $version);
check('Zen Cart 2.0.0 to 3.0.0', $m['zcVersions'][0] === 'v2.0.0' && end($m['zcVersions']) === 'v3.0.0' && !in_array('v1.5.8', $m['zcVersions'], true));
check('author', $m['pluginAuthor'] === 'myZenCartZone.com (dbltoe)');
check('no database: ReadMe button, no Settings button', strpos($m['pluginDescription'], '>ReadMe</a>') !== false && strpos($m['pluginDescription'], '>Settings<') === false);
check('superusers are asked about only once SUPERUSER_PROFILE exists (3.0.0 reads this early)', strpos($src['manifest.php'], "function_exists('zen_is_superuser') && defined('SUPERUSER_PROFILE')") !== false);
check('no version folder path in it', strpos($src['manifest.php'], 'zc_plugins/EmailBcc/v') === false);
foreach (['Forum', 'Github'] as $link) {
    if (preg_match("~^\\\$ebcc{$link}Url = '';~m", $src['manifest.php']) === 1) {
        echo "  --    no $link address yet; its button is left out\n";
    }
}
check('Forum Thread and GitHub buttons, and the thread in the README', substr_count($m['pluginDescription'], 'role="button"') === 3
    && strpos($m['pluginDescription'], 'href="https://www.zen-cart.com/threads/207598?page=1#post-1348612" target="_blank" rel="noopener noreferrer"') !== false
    && $m['github_repo'] === 'https://github.com/dbltoe/Email_BCC' && strpos($src['README.md'], 'https://www.zen-cart.com/threads/207598?page=1#post-1348612') !== false);

section('README and license');
$readme = $src['README.md'];
check('both copies are identical', md5_file(eb_root() . '/README.md') === md5($readme));
check('top line', strpos($readme, "# Email BCC\n\nVersion " . ltrim($version, 'v') . " \u{00B7} Zen Cart 2.0.0 through 3.0.0 \u{00B7} PHP 8.0 through 8.5 \u{00B7} GPL v2 \u{00B7} by myZenCartZone.com (dbltoe)\n") === 0);
check('ends with the license and copyright', preg_match("~\n## License\n\nEmail BCC is free software under the GNU General Public License, version 2 .*Copyright \u{00A9} 2026 myZenCartZone\.com \(dbltoe\)\.\n$~", $readme) === 1);
check('LICENSE is the GPL v2 text', md5(str_replace("\r\n", "\n", file_get_contents(eb_root() . '/LICENSE'))) === '570a9b3749dd0463a1778803b12a6dce');
foreach ($php as $name => $text) {
    check("$name: package and license lines", strpos($text, '@package  EmailBcc') !== false && strpos($text, '@license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0') !== false);
}
$plain = preg_replace('~```.*?```|`[^`\n]*`~s', '', $readme);
check('only the Markdown the page can show', preg_match('~</?[a-z][^>\n]*>|\]\(|!\[|^[ \t]+(-|\d+\.)[ \t]|^#{4,}~im', $plain) === 0);
preg_match_all("~'title' => '([^']+)'~", $src['Installer/ScriptedInstaller.php'], $titles);
$missing = array_filter($titles[1], static function ($t) use ($readme) {
    return strpos($t, 'Email BCC: ') !== 0 && strpos($readme, "**$t**") === false;
});
check('every setting is in the README under its exact name' . ($missing ? ': ' . implode(', ', $missing) : ''), $missing === []);
check('the README\'s first values match the installer', (static function () use ($readme, $src) {
    preg_match_all("~'title' => '(Copy [^']+)',\s+'value' => '(true|false)'~", $src['Installer/ScriptedInstaller.php'], $s, PREG_SET_ORDER);
    foreach ($s as $x) {
        if (preg_match('~\*\*' . preg_quote($x[1], '~') . '\*\* \|[^|]+\| (On|Off) \|~', $readme, $r) !== 1 || ($r[1] === 'On') !== ($x[2] === 'true')) {
            return false;
        }
    }
    return count($s) === 6;
})());

section('the admin ReadMe page');
$page = $src['admin/email_bcc_readme.php'];
$gen = 'F:/Module License_ReadMe/tools/make_readme_page.php';
if (is_file($gen)) {
    $temp = tempnam(sys_get_temp_dir(), 'eb');
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($gen) . ' ' . escapeshellarg($temp) . ' "Email BCC" EmailBcc email_bcc ebcc 2>&1');
    check('exactly what the shared generator makes', md5_file($temp) === md5($page));
    unlink($temp);
}
$a = strpos($page, "if (!function_exists('ebcc_markdown_html'))");
eval(substr($page, $a, strpos($page, '$ebccReadmeFile') - $a));
$html = ebcc_markdown_html($readme);
check('the guide renders: headings, tables, nothing left over', substr_count($html, '<h2>') === preg_match_all('~^## ~m', $readme) && substr_count($html, '<table>') === 1 && strpos($html, '**') === false && strpos($html, '`') === false);

section('wording');
$words = implode("\n", $src);
check('American spelling, no stiff phrasing', preg_match('~\b(colour|centre|organis|customis|recognis|behaviour|licence|authoris|cancelled|whilst|shall|in order to)~i', $words) === 0);
check('no em dashes in the README', strpos($readme, "\u{2014}") === false);
check('LF endings, no tabs', strpos($words, "\r") === false && strpos($words, "\t") === false);

section('security');
check('only php, md and txt files', array_diff(array_unique(array_map(static function ($f) {
    return pathinfo($f, PATHINFO_EXTENSION);
}, array_keys($src))), ['php', 'md', 'txt']) === []);
$noPage = implode("\n", array_diff_key($php, ['admin/email_bcc_readme.php' => 1]));
check('no dynamic code, encoding or shell', preg_match('~(?<![a-z_$>:.])(eval|exec|system|passthru|shell_exec|proc_open|popen|create_function|assert|base64_\w+|gzinflate|str_rot13|unserialize)\s*\(~i', $allPhp) === 0);
check('no file or network access outside the ReadMe page', preg_match('~\b(fopen|file_get_contents|file_put_contents|readfile|unlink|copy|rename|curl_\w+|fsockopen|stream_socket_client|mail)\s*\(~i', $noPage) === 0);
check('request data: only the page name, only compared', preg_match_all('~\$_(GET|POST|REQUEST|COOKIE|SERVER|FILES|SESSION)~', $noPage) === 2 && substr_count($noPage, "isset(\$_GET['cmd']) ? (string)\$_GET['cmd'] : 'home'") === 1);
check('nothing is printed', preg_match('~\b(echo|print|printf|print_r|var_dump)\b\s*[(\'"$]|<\?=~', $noPage) === 0);
check('every table through its constant', preg_match('~\b(FROM|INTO|UPDATE)\s+(?!["\s])[a-z_]+\b~', preg_replace('~/\*.*?\*/|//[^\n]*~s', '', $noPage)) === 0);
$guards = array_filter($php, static function ($t, $n) {
    return $n !== 'manifest.php' && strpos(implode("\n", array_slice(explode("\n", $t), 0, 40)), "defined('IS_ADMIN_FLAG')") === false;
}, ARRAY_FILTER_USE_BOTH);
check('every file but the manifest has the direct-access guard' . ($guards ? ': ' . implode(', ', array_keys($guards)) : ''), $guards === []);
check('the notice escapes the address', strpos($noPage, "htmlspecialchars(\$addresses, ENT_QUOTES, 'UTF-8')") !== false);
// The two button links are the only addresses allowed, once each, and only in the manifest.
$urls = [];
foreach ($php as $name => $text) {
    if (strpos($noPage, $text) === false && strpos($name, 'readme') !== false) {
        continue; // the generated guide page, as above
    }
    preg_match_all('~https?://(?!www\.gnu\.org)[^\'"\s]+~', $text, $found);
    foreach ($found[0] as $url) {
        $urls[] = $name . ' ' . $url;
    }
}
check('no address in the code but the two button links', $urls === ['manifest.php https://github.com/dbltoe/Email_BCC', 'manifest.php https://www.zen-cart.com/threads/207598?page=1#post-1348612']);

section('package');
$name = 'email_bcc_' . $version;
$zipFile = eb_root() . "/$name.zip";
if (!is_file($zipFile)) {
    echo "  --    not built yet (tools\\build_package.ps1)\n";
} elseif (class_exists('ZipArchive')) {
    $zip = new ZipArchive();
    $zip->open($zipFile);
    $got = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $got[$zip->getNameIndex($i)] = md5($zip->getFromIndex($i));
    }
    $want = ["$name/README.md" => md5($readme), "$name/LICENSE" => md5_file(eb_root() . '/LICENSE')];
    foreach ($src as $f => $text) {
        $want["$name/zc_plugins/EmailBcc/$version/$f"] = md5($text);
    }
    ksort($got);
    ksort($want);
    check('the zip is exactly the current source', $got === $want);
}
eb_done('manifest, README, wording and security');
