$ErrorActionPreference = 'Stop'

$root = Split-Path $PSScriptRoot -Parent
$main = Join-Path $root 'md-for-agents.php'
$content = Get-Content $main -Raw

if ($content -notmatch '(?m)^ \* Version:\s*([0-9.]+)') {
    throw 'Could not read the plugin version from md-for-agents.php.'
}

$version = $Matches[1]
$stage = Join-Path $env:TEMP 'md-for-agents-package'
$plugin = Join-Path $stage 'md-for-agents'

if (Test-Path $stage) {
    Remove-Item $stage -Recurse -Force
}

New-Item -ItemType Directory -Path $plugin -Force | Out-Null

foreach ($file in @('md-for-agents.php', 'uninstall.php', 'readme.txt', 'LICENSE', 'index.php')) {
    Copy-Item (Join-Path $root $file) (Join-Path $plugin $file)
}

foreach ($dir in @('includes', 'admin', 'assets', 'languages')) {
    $source = Join-Path $root $dir
    if (Test-Path $source) {
        Copy-Item $source (Join-Path $plugin $dir) -Recurse
    }
}

& (Join-Path $PSScriptRoot 'brand-check.ps1') -Path $plugin

$dist = Join-Path $root 'dist'
New-Item -ItemType Directory -Path $dist -Force | Out-Null

$zip = Join-Path $dist ("md-for-agents-{0}.zip" -f $version)

if (Test-Path $zip) {
    Remove-Item $zip -Force
}

Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem

$stream = [System.IO.File]::Open($zip, [System.IO.FileMode]::Create)
$archive = New-Object System.IO.Compression.ZipArchive($stream, [System.IO.Compression.ZipArchiveMode]::Create)

Get-ChildItem -Path $plugin -Recurse -File | ForEach-Object {
    $relative = $_.FullName.Substring($plugin.Length + 1).Replace('\', '/')
    $entry = $archive.CreateEntry('md-for-agents/' + $relative, [System.IO.Compression.CompressionLevel]::Optimal)
    $entryStream = $entry.Open()
    $fileStream = [System.IO.File]::OpenRead($_.FullName)
    $fileStream.CopyTo($entryStream)
    $fileStream.Dispose()
    $entryStream.Dispose()
}

$archive.Dispose()
$stream.Dispose()

$kb = [math]::Round((Get-Item $zip).Length / 1KB, 1)
Write-Host ("Built {0} ({1} KB)" -f $zip, $kb)
