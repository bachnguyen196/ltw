$ErrorActionPreference = 'Stop'
$projectRoot = [IO.Path]::GetFullPath((Split-Path -Parent $PSScriptRoot))
$runtime = Join-Path $projectRoot '.runtime'
function Get-OwnedProcess($State, [string]$Name, [string]$Argument) {
    $process = Get-Process -Id $State.pid -ErrorAction SilentlyContinue
    if (-not $process) { return $null }
    $null = $process.Handle
    $command = (Get-CimInstance Win32_Process -Filter "ProcessId=$($State.pid)").CommandLine
    $sameStart = $process.StartTime.ToUniversalTime().Ticks -eq ([datetime]$State.started).ToUniversalTime().Ticks
    if (-not $sameStart -or $process.ProcessName -ne $Name -or -not $command -or -not $command.Contains($Argument)) {
        throw 'Tien trinh khong khop ban ghi khoi dong. Khong dung tien trinh nay.'
    }
    return $process
}
try {
    $webStateFile = Join-Path $runtime 'web-process.json'
    if (Test-Path -LiteralPath $webStateFile) {
        $state = Get-Content -LiteralPath $webStateFile -Raw -Encoding UTF8 | ConvertFrom-Json
        $process = Get-OwnedProcess $state 'php' ([string]$state.router)
        if ($process) {
            Stop-Process -Id $process.Id
            Wait-Process -Id $process.Id -Timeout 10 -ErrorAction SilentlyContinue
        }
        Remove-Item -LiteralPath $webStateFile
        Write-Host 'Da dung website cua du an.'
    } else { Write-Host 'Website khong chay hoac chua duoc bo khoi dong quan ly.' }
    $urlFile = Join-Path $runtime 'url.txt'
    if (Test-Path -LiteralPath $urlFile) { Remove-Item -LiteralPath $urlFile }
    $mysqlStateFile = Join-Path $runtime 'mysql-process.json'
    if (Test-Path -LiteralPath $mysqlStateFile) {
        $state = Get-Content -LiteralPath $mysqlStateFile -Raw -Encoding UTF8 | ConvertFrom-Json
        $process = Get-OwnedProcess $state 'mysqld' ([string]$state.config)
        if ($process) {
            $toolsRoot = [IO.Path]::GetFullPath((Join-Path $env:LOCALAPPDATA 'NguoiVanChuyen\tools'))
            $admin = [IO.Path]::GetFullPath([string]$state.admin)
            if (-not $admin.StartsWith($toolsRoot + '\', [StringComparison]::OrdinalIgnoreCase) -or [IO.Path]::GetFileName($admin) -ne 'mysqladmin.exe') { throw 'Duong dan mysqladmin khong hop le.' }
            $shutdown = Start-Process -FilePath $admin -ArgumentList "--defaults-file=`"$($state.config)`" shutdown" -WorkingDirectory (Split-Path -Parent $admin) -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $runtime 'mysql-stop-out.log') -RedirectStandardError (Join-Path $runtime 'mysql-stop-error.log')
            $null = $shutdown.Handle
            if (-not $shutdown.WaitForExit(20000) -or $shutdown.ExitCode -ne 0) { throw 'MySQL chua dung duoc. Xem .runtime/mysql-stop-error.log; du lieu van duoc giu.' }
            if (-not $process.WaitForExit(20000)) { throw 'MySQL chua dung trong 20 giay. Du lieu van duoc giu.' }
        }
        Remove-Item -LiteralPath $mysqlStateFile
        Write-Host 'Da dung MySQL rieng. Du lieu duoc giu cho lan sau.'
    } else { Write-Host 'Khong dung MySQL/XAMPP cua cac chuong trinh khac.' }
} catch { Write-Host $_.Exception.Message -ForegroundColor Red; exit 1 }
