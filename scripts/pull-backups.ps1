<#
.SYNOPSIS
  Copies the server's newest ERP backups to this PC (a second, independent copy).

.DESCRIPTION
  Run it by hand or from Windows Task Scheduler (daily, e.g. 09:00). It uses the same SSH key you use to deploy.
  Put -Destination inside OneDrive / Google Drive / an external disk to get a third copy for free.
  The files are the normal (not encrypted) backups: keep the folder private (BitLocker or an encrypted drive).

  Example:
    powershell -ExecutionPolicy Bypass -File scripts\pull-backups.ps1 `
      -HostName 46.202.172.247 -Port 65002 -User u214578691 `
      -Key $HOME\.ssh\hostinger_alnour -Destination D:\ERP-backups
#>
param(
    [Parameter(Mandatory)] [string] $HostName,
    [Parameter(Mandatory)] [int] $Port,
    [Parameter(Mandatory)] [string] $User,
    [Parameter(Mandatory)] [string] $Key,
    [string] $Destination = "$HOME\ERP-backups",
    [int] $Keep = 60,
    [string] $RemoteDir = "erp/storage/app/backups"
)

$ErrorActionPreference = 'Stop'
New-Item -ItemType Directory -Force -Path $Destination | Out-Null
$sshOpts = @('-i', $Key, '-P', $Port, '-o', 'BatchMode=yes', '-o', 'ConnectTimeout=20')

# One connection only (Hostinger blocks SSH after many quick connections): scp the whole folder pattern.
& scp @sshOpts "${User}@${HostName}:$RemoteDir/erp-*" $Destination
if ($LASTEXITCODE -ne 0) { throw "scp failed (exit $LASTEXITCODE)" }

# Verify every database backup against its .sha256 sidecar.
$bad = 0
Get-ChildItem $Destination -Filter 'erp-*.ndjson.gz' | ForEach-Object {
    $side = "$($_.FullName).sha256"
    if (-not (Test-Path $side)) { Write-Warning "No checksum file for $($_.Name)"; $bad++; return }
    $expected = ((Get-Content $side -Raw).Trim() -split '\s+')[0].ToLower()
    $actual = (Get-FileHash $_.FullName -Algorithm SHA256).Hash.ToLower()
    if ($expected -ne $actual) { Write-Warning "CHECKSUM MISMATCH: $($_.Name)"; $bad++ }
}

# Keep the newest $Keep database backups (and their sidecars / file archives), delete the rest.
$all = Get-ChildItem $Destination -Filter 'erp-*.ndjson.gz' | Sort-Object Name -Descending
foreach ($old in ($all | Select-Object -Skip $Keep)) {
    $stem = $old.FullName -replace '\.ndjson\.gz$', ''
    Remove-Item -Force -ErrorAction SilentlyContinue $old.FullName, "$($old.FullName).sha256", "$stem-files.zip", "$stem-files.zip.sha256"
}

$latest = $all | Select-Object -First 1
if ($latest) { Write-Host ("Latest backup on this PC: {0}  ({1:N0} KB, {2})" -f $latest.Name, ($latest.Length / 1KB), $latest.LastWriteTime) }
if ($bad -gt 0) { throw "$bad backup file(s) failed verification." }
Write-Host "OK: backups copied and verified into $Destination"
