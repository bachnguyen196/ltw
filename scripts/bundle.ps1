$ErrorActionPreference = 'Stop'
$projectRoot = [IO.Path]::GetFullPath((Split-Path -Parent $PSScriptRoot))
try {
    & (Join-Path $PSScriptRoot 'start.ps1') -PrepareOnly
    if ($LASTEXITCODE -ne 0) { throw 'Chua chuan bi du moi truong.' }
    if (-not (Test-Path -LiteralPath (Join-Path $projectRoot '.runtime\packages\vc\sha256.json'))) { throw 'Chua co DLL VC++ de mang di. Chay KHOI-DONG.cmd -Portable truoc roi thu lai.' }
    Add-Type -AssemblyName System.IO.Compression
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $destination = Join-Path (Split-Path -Parent $projectRoot) ('NguoiVanChuyen-may-truong-' + (Get-Date -Format 'yyyyMMdd-HHmmss') + '.zip')
    $stream = [IO.File]::Open($destination, [IO.FileMode]::CreateNew)
    $zip = New-Object IO.Compression.ZipArchive($stream, [IO.Compression.ZipArchiveMode]::Create)
    try {
        Write-Host 'Dang dong goi ma nguon, du lieu ban dau va moi truong...'
        foreach ($file in Get-ChildItem -LiteralPath $projectRoot -Recurse -File -Force) {
            $relative = $file.FullName.Substring($projectRoot.Length + 1).Replace('\','/')
            if ($relative -match '^\.git/' -or $relative -eq 'config.local.php' -or $relative -match '\.log$') { continue }
            if ($relative.StartsWith('.runtime/') -and -not $relative.StartsWith('.runtime/packages/')) { continue }
            if ($relative -match '\.download$') { continue }
            $level = [IO.Compression.CompressionLevel]::Optimal
            if ($relative.StartsWith('.runtime/packages/')) { $level = [IO.Compression.CompressionLevel]::NoCompression }
            [IO.Compression.ZipFileExtensions]::CreateEntryFromFile($zip, $file.FullName, "PHP/$relative", $level) | Out-Null
        }
        $mode = $zip.CreateEntry('PHP/.runtime/portable-mode')
        $writer = New-Object IO.StreamWriter($mode.Open())
        try { $writer.Write('1') } finally { $writer.Dispose() }
    } finally { $zip.Dispose(); $stream.Dispose() }
    Write-Host "DA TAO: $destination" -ForegroundColor Green
    Write-Host 'Chep file ZIP nay vao USB. Tren may truong: giai nen, mo PHP, nhap dup KHOI-DONG.cmd.'
    $destination | Set-Content -LiteralPath (Join-Path $projectRoot '.runtime\last-bundle.txt') -Encoding UTF8
} catch { Write-Host $_.Exception.Message -ForegroundColor Red; exit 1 }
