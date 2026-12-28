<#
    Lint and every harness on PHP 8.0 to 8.5, one job per PHP version, side by side.
    A harness passes only when it prints its own PASS: line and no PHP message.
#>
param([string] $PhpDir = 'F:\zclab\php')

$here = $PSScriptRoot
$jobs = foreach ($v in '80', '81', '82', '83', '84', '85') {
    Start-Job -Name $v -ArgumentList $v, "$PhpDir\php$v\php.exe", $here -ScriptBlock {
        param($v, $exe, $here)
        if (-not (Test-Path $exe)) { return [pscustomobject]@{ V = $v; Runs = 0; Bad = @("PHP $v not found") } }
        $bad = @(); $runs = 0
        foreach ($f in Get-ChildItem (Join-Path (Split-Path $here) 'zc_plugins') -Recurse -Filter *.php) {
            if (((& $exe -l $f.FullName 2>&1) -join "`n") -notmatch 'No syntax errors') { $bad += "lint: $($f.FullName)" }
        }
        foreach ($h in Get-ChildItem $here -Filter *.php | Where-Object { $_.Name -notlike '_*' }) {
            $out = (& $exe -d error_reporting=E_ALL -d display_errors=1 $h.FullName 2>&1) -join "`n"
            $runs++
            if ($LASTEXITCODE -ne 0 -or $out -notmatch '(?m)^PASS:' -or $out -match '(?m)^(PHP )?(Warning|Deprecated|Notice|Fatal error|Parse error):') {
                $bad += "$($h.Name): " + (($out -split "`n" | Select-String 'FAIL|ABORT|Warning|Deprecated|Fatal|Notice' | Select-Object -First 6) -join "`n    ")
            }
        }
        [pscustomobject]@{ V = $v; Runs = $runs; Bad = $bad }
    }
}
$results = $jobs | Wait-Job | Receive-Job
$jobs | Remove-Job
foreach ($r in $results) { "PHP $($r.V): lint + $($r.Runs) harnesses, $(@($r.Bad).Count) problem(s)"; $r.Bad }
if (@($results).Count -ne 6 -or @($results | Where-Object { @($_.Bad).Count -gt 0 -or $_.Runs -eq 0 }).Count) { 'FAILED'; exit 1 }
'ALL GREEN'
