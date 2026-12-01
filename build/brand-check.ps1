param(
    [Parameter(Mandatory = $true)]
    [string]$Path
)

$ErrorActionPreference = 'Stop'

$banned = @(
    'Cloudflare',
    'Cloudflare Workers',
    'Markdown for Agents',
    'LLM Markdown',
    'Markdown for AI Agents',
    'JumpsuitAI',
    'Website LLMs.txt',
    'Markdown Mirror',
    'Mescio'
)

$extensions = @('.php', '.js', '.css', '.txt', '.md', '.json', '.html')
$files = Get-ChildItem -Path $Path -Recurse -File | Where-Object { $extensions -contains $_.Extension }

$hits = @()

foreach ($term in $banned) {
    $found = $files | Select-String -Pattern $term -SimpleMatch
    if ($found) {
        $hits += $found
    }
}

if ($hits.Count -gt 0) {
    $hits | ForEach-Object { "{0}:{1}: {2}" -f $_.Path, $_.LineNumber, $_.Line.Trim() }
    throw 'Banned brand term found in the release package.'
}

Write-Host 'Brand check passed.'
