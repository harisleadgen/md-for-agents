$ErrorActionPreference = 'Continue'

$root = Split-Path $PSScriptRoot -Parent
$nodeDir = Join-Path $env:LOCALAPPDATA 'Temp\opencode\node-clean\node-v26.13.1-win-x64'
$env:PATH = "$nodeDir;$env:PATH"

$combos = @(
    @{ php = '7.4'; wp = '6.4'; port = 9401 },
    @{ php = '8.0'; wp = '6.6'; port = 9402 },
    @{ php = '8.1'; wp = '6.7'; port = 9403 },
    @{ php = '8.4'; wp = 'latest'; port = 9404 }
)

$results = @()

foreach ( $combo in $combos ) {
    $label = "PHP $($combo.php) / WP $($combo.wp)"
    $port = $combo.port
    $log = Join-Path $root "build\matrix-$($combo.php)-$($combo.wp).log"
    $err = Join-Path $root "build\matrix-$($combo.php)-$($combo.wp).err"

    Remove-Item $log, $err -ErrorAction SilentlyContinue
    Get-NetTCPConnection -LocalPort $port -ErrorAction SilentlyContinue | ForEach-Object {
        Stop-Process -Id $_.OwningProcess -Force -ErrorAction SilentlyContinue
    }

    $process = Start-Process -FilePath (Join-Path $nodeDir 'npx.cmd') -ArgumentList @(
        '--yes', '@wp-playground/cli@latest', 'server',
        "--php=$($combo.php)",
        "--wp=$($combo.wp)",
        '--blueprint=build/playground.json',
        '--blueprint-may-read-adjacent-files',
        "--port=$port",
        '--verbosity=quiet'
    ) -WorkingDirectory $root -RedirectStandardOutput $log -RedirectStandardError $err -PassThru -WindowStyle Hidden

    $ready = $false

    for ( $i = 0; $i -lt 90; $i++ ) {
        Start-Sleep -Seconds 2
        try {
            $response = Invoke-WebRequest "http://127.0.0.1:$port/" -UseBasicParsing -TimeoutSec 3
            if ( $response.StatusCode -eq 200 ) {
                $ready = $true
                break
            }
        } catch {
        }
    }

    $result = [ordered]@{
        combo  = $label
        ready  = $ready
        home   = ''
        post   = ''
        search = ''
        errors = ''
    }

    if ( $ready ) {
        $result.home = (curl.exe -sS --max-time 20 -o NUL -w "%{http_code} %{content_type}" "http://127.0.0.1:$port/index.md")
        $result.post = (curl.exe -sS --max-time 20 -o NUL -w "%{http_code} %{content_type}" "http://127.0.0.1:$port/?p=1&output_format=md")
        $result.search = (curl.exe -sS --max-time 20 -o NUL -w "%{http_code} %{content_type}" "http://127.0.0.1:$port/.well-known/search?q=wordpress")
    } else {
        $result.errors = (Get-Content $err -Tail 20 -ErrorAction SilentlyContinue) -join ' | '
    }

    $results += [pscustomobject]$result

    Get-NetTCPConnection -LocalPort $port -ErrorAction SilentlyContinue | ForEach-Object {
        Stop-Process -Id $_.OwningProcess -Force -ErrorAction SilentlyContinue
    }
    Stop-Process -Id $process.Id -Force -ErrorAction SilentlyContinue
    Start-Sleep -Seconds 3
}

$results | Format-Table -AutoSize | Out-String | Write-Host
$results | ConvertTo-Json | Set-Content (Join-Path $root 'build\matrix-results.json') -Encoding UTF8
