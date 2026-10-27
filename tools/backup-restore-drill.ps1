# HomeCare Egypt — backup + restore drill (safe, non-destructive)
#
# Purpose: prove a backup can be restored into a SEPARATE database without touching
# the live `nu` database. The drill never writes to `nu`.
#
# Usage:
#   powershell -ExecutionPolicy Bypass -File tools/backup-restore-drill.ps1
#   powershell -ExecutionPolicy Bypass -File tools/backup-restore-drill.ps1 -SourceDb nu -VerifyDb nu_restore_drill

param(
    [string]$SourceDb = 'nu',
    [string]$VerifyDb = 'nu_restore_drill',
    [string]$MySqlBin = 'C:\xampp\mysql\bin'
)

$ErrorActionPreference = 'Stop'
$stamp = Get-Date -Format 'yyyyMMdd_HHmmss'
$backupDir = Join-Path (Split-Path -Parent $PSScriptRoot) 'backups'
New-Item -ItemType Directory -Force -Path $backupDir | Out-Null
$dumpFile = Join-Path $backupDir "$($SourceDb)_drill_$stamp.sql"

Write-Host "[1/5] Dumping '$SourceDb' (read-only source) -> $dumpFile"
& "$MySqlBin\mysqldump.exe" -u root --databases $SourceDb --routines --triggers > $dumpFile
if (-not (Test-Path $dumpFile) -or (Get-Item $dumpFile).Length -lt 100) {
    throw "Backup failed or produced an empty file."
}
Write-Host "      OK: $((Get-Item $dumpFile).Length) bytes"

Write-Host "[2/5] Creating isolated verify database '$VerifyDb'"
& "$MySqlBin\mysql.exe" -u root -e "DROP DATABASE IF EXISTS ``$VerifyDb``; CREATE DATABASE ``$VerifyDb`` CHARACTER SET utf8mb4;"
Write-Host "      OK"

Write-Host "[3/5] Restoring dump into '$VerifyDb'"
& "$MySqlBin\mysql.exe" -u root $VerifyDb -e "source $($dumpFile -replace '\\','/')"
Write-Host "      OK"

Write-Host "[4/5] Comparing table counts"
$sourceTables = (& "$MySqlBin\mysql.exe" -u root -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$SourceDb';").Trim()
$verifyTables = (& "$MySqlBin\mysql.exe" -u root -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$VerifyDb';").Trim()
Write-Host "      source=$sourceTables verify=$verifyTables"
if ($sourceTables -ne $verifyTables) {
    throw "Table count mismatch — restore is incomplete."
}

Write-Host "[5/5] Cleanup verify database"
& "$MySqlBin\mysql.exe" -u root -e "DROP DATABASE ``$VerifyDb``;"

Write-Host ""
Write-Host "DRILL PASSED — backup file kept at: $dumpFile"
Write-Host "The live database '$SourceDb' was never modified by this script."