# HomeCare Egypt — local security smoke checks
# Read-only HTTP checks; does not exploit or mutate data.
param([string]$BaseUrl = 'http://127.0.0.1:8000/api/v1')
$ErrorActionPreference = 'Stop'

function Check($name, $method, $url, $expected) {
    try {
        $r = Invoke-WebRequest -Method $method -Uri "$BaseUrl$url" -UseBasicParsing -ErrorAction Stop
        $code = [int]$r.StatusCode
    } catch {
        $code = [int]$_.Exception.Response.StatusCode.value__
    }
    $ok = $code -eq $expected
    Write-Host ("{0,-42} {1} ({2})" -f $name, ($(if ($ok) {'PASS'} else {'FAIL'})), $code)
    if (-not $ok) { $global:failed = $true }
}

$failed = $false
Check 'Guest cannot list patients' 'GET' '/patients' 401
Check 'Guest cannot list admin queues' 'GET' '/admin/queues' 401
Check 'Guest cannot read a guessed patient' 'GET' '/patients/1' 401
Check 'Public service catalog is reachable' 'GET' '/services' 200
Check 'Health endpoint is reachable' 'GET' '/health' 200

if ($failed) { exit 1 }
Write-Host 'SECURITY SMOKE PASSED'
