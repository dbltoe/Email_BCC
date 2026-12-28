<?php
/**
 * Shared scaffolding for the Email BCC harnesses: check(), a fake database,
 * and Zen Cart's own notifier and PHPMailer, read from the rig's checkouts.
 */

error_reporting(E_ALL);

$GLOBALS['eb_failures'] = 0;

function eb_root()
{
    return str_replace('\\', '/', dirname(__DIR__));
}

function eb_plugin_dir()
{
    $found = glob(eb_root() . '/zc_plugins/EmailBcc/v*', GLOB_ONLYDIR);
    if (count($found) !== 1) {
        fwrite(STDERR, "expected one version folder\n");
        exit(2);
    }
    return $found[0];
}

function check($label, $cond)
{
    if (!is_string($label) || !is_bool($cond)) {
        fwrite(STDERR, "\n  ABORT check() takes (label, bool)\n");
        exit(2);
    }
    if (!$cond) {
        $GLOBALS['eb_failures']++;
    }
    echo ($cond ? '  ok    ' : '  FAIL  ') . $label . "\n";
}

function section($title)
{
    echo "\n[$title]\n";
}

function eb_done($summary)
{
    if ($GLOBALS['eb_failures'] > 0) {
        echo "\nFAIL: {$GLOBALS['eb_failures']} check(s) failed -- $summary\n";
        exit(1);
    }
    echo "\nPASS: $summary\n";
    exit(0);
}

class EbResult
{
    public $fields = [];
    public $EOF = true;

    public function __construct(array $rows = [])
    {
        $this->fields = $rows[0] ?? [];
        $this->EOF = ($rows === []);
    }
}

/** Records statements; $answers maps text in a statement to its rows. */
class EbDb
{
    public $log = [];
    public $answers = [];

    public function Execute($sql, $limit = null, $cache = false, $seconds = 0, $remove = false)
    {
        $sql = preg_replace('/\s+/', ' ', trim($sql));
        $this->log[] = $sql;
        foreach ($this->answers as $needle => $rows) {
            if (stripos($sql, $needle) !== false) {
                return new EbResult($rows);
            }
        }
        return new EbResult();
    }

    public function prepare_input($s)
    {
        return addslashes((string)$s);
    }

    public function matching($needle)
    {
        return array_values(array_filter($this->log, static function ($s) use ($needle) {
            return stripos($s, $needle) !== false;
        }));
    }
}

/** Run a PHP snippet in its own process, for a second set of constants. */
function eb_child($file, $arg)
{
    $out = [];
    $status = 1;
    exec(escapeshellarg(PHP_BINARY) . ' -d error_reporting=E_ALL -d display_errors=1 ' . escapeshellarg($file) . ' ' . escapeshellarg($arg) . ' 2>&1', $out, $status);
    $text = implode("\n", $out);
    echo $text . "\n";
    if ($status !== 0 || preg_match('/^PASS:/m', $text) !== 1) {
        $GLOBALS['eb_failures']++;
    }
}

/** Every shipped file: relative path => contents. */
function eb_sources()
{
    $dir = eb_plugin_dir();
    $all = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
        $path = str_replace('\\', '/', $f->getPathname());
        $all[substr($path, strlen($dir) + 1)] = file_get_contents($path);
    }
    ksort($all);
    return $all;
}
