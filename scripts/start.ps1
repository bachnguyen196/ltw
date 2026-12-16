param([switch]$NoBrowser, [switch]$Portable, [switch]$PrepareOnly)
$ErrorActionPreference = 'Stop'
$projectRoot = [IO.Path]::GetFullPath((Split-Path -Parent $PSScriptRoot))
$runtime = Join-Path $projectRoot '.runtime'
New-Item -ItemType Directory -Force -Path $runtime | Out-Null
function Test-Port([int]$Port) {
    $client = New-Object System.Net.Sockets.TcpClient
    try { $task = $client.ConnectAsync('127.0.0.1', $Port); return ($task.Wait(300) -and $client.Connected) } catch { return $false } finally { $client.Dispose() }
}
function Wait-Port([int]$Port) {
    for ($attempt = 0; $attempt -lt 120; $attempt++) { if (Test-Port $Port) { return }; Start-Sleep -Milliseconds 300 }
    throw "Cong $Port chua san sang. Xem log trong .runtime."
}
try {
    $normalizedRoot = $projectRoot.Replace('\','/').ToLowerInvariant()
    $sha = [System.Security.Cryptography.SHA256]::Create()
    try { $instance = ([BitConverter]::ToString($sha.ComputeHash([Text.Encoding]::UTF8.GetBytes($normalizedRoot)))).Replace('-','').ToLowerInvariant() } finally { $sha.Dispose() }
    $lock = New-Object Threading.Mutex($false, "Local\NguoiVanChuyen-$instance")
    if (-not $lock.WaitOne(0)) { throw 'Mot cua so khac dang khoi dong du an. Hay doi cua so do hoan tat.' }
    $ownsLock = $true
    . (Join-Path $PSScriptRoot 'runtime.ps1')
    Write-Host '[1/4] Kiem tra PHP va MySQL...'
    $xamppRoots = @($env:XAMPP_HOME, (Join-Path $projectRoot 'xampp'), 'D:\xampp', 'C:\xampp', 'E:\xampp', 'F:\xampp') | Where-Object { $_ -and (Test-Path -LiteralPath ([IO.Path]::Combine($_, 'php\php.exe')) -ErrorAction SilentlyContinue) }
    $xamppRoot = $xamppRoots | Select-Object -First 1
    $packagedPortable = Test-Path -LiteralPath (Join-Path $runtime 'portable-mode')
    if ($PrepareOnly -or $Portable -or $packagedPortable -or -not $xamppRoot) {
        $phpExecutable = Prepare-PortableTools
        if ($PrepareOnly) { Write-Host 'Da chuan bi du PHP, MySQL va DLL mang di.'; return }
        Start-PortableDatabase $phpExecutable $instance
        $xamppRoot = $null
    } else {
        $phpExecutable = Join-Path $xamppRoot 'php\php.exe'
    }
    $configCommand = '$c=require $argv[1];echo json_encode($c);'
    $dbConfig = (& $phpExecutable -r $configCommand (Join-Path $projectRoot 'config.php')) | ConvertFrom-Json
    if ($LASTEXITCODE -ne 0) { throw 'Khong doc duoc config.php.' }
    $dbHost = '127.0.0.1'; $dbPort = 3306
    if ($dbConfig.dsn -match 'host=([^;]+)') { $dbHost = $Matches[1] }
    if ($dbConfig.dsn -match 'port=(\d+)') { $dbPort = [int]$Matches[1] }
    if ($dbHost -in @('localhost','127.0.0.1') -and -not (Test-Port $dbPort)) {
        if ($dbPort -ne 3306) { throw 'Hay mo MySQL dung cong da khai bao trong config.local.php.' }
        if (-not $xamppRoot) { throw 'Hay khoi dong MySQL tren cong 3306 truoc.' }
        $mysqlExecutable = Join-Path $xamppRoot 'mysql\bin\mysqld.exe'
        $mysqlConfig = Join-Path $xamppRoot 'mysql\bin\my.ini'
        Start-Process -FilePath $mysqlExecutable -ArgumentList "--defaults-file=`"$mysqlConfig`" --bind-address=127.0.0.1" -WindowStyle Hidden -RedirectStandardOutput (Join-Path $runtime 'mysql-out.log') -RedirectStandardError (Join-Path $runtime 'mysql-error.log') | Out-Null
        Wait-Port 3306
    }
    Write-Host '[2/4] Khoi tao CSDL va du lieu mau neu can...'
    & $phpExecutable (Join-Path $PSScriptRoot 'install.php')
    if ($LASTEXITCODE -ne 0) { throw 'Khong khoi tao duoc CSDL. Kiem tra config.php va MySQL.' }
    Write-Host '[3/4] Khoi dong website...'
    $normalizedRoot = $projectRoot.Replace('\','/').ToLowerInvariant()
    $sha = [System.Security.Cryptography.SHA256]::Create()
    try { $instance = ([BitConverter]::ToString($sha.ComputeHash([Text.Encoding]::UTF8.GetBytes($normalizedRoot)))).Replace('-','').ToLowerInvariant() } finally { $sha.Dispose() }
    $webPort = 0
    $freePort = 0
    foreach ($candidate in 8080..8090) {
        if (Test-Port $candidate) {
            $health = $null
            try { $health = Invoke-RestMethod -Uri "http://127.0.0.1:$candidate/health.php" -TimeoutSec 2 } catch { }
                if ($health.app -eq 'aha-drivers' -and $health.instance -eq $instance) {
                    $expectedMode = if ($env:APP_PORTABLE_DB_PORT) { 'portable' } else { 'configured' }
                    $currentMode = if ($health.database_mode) { $health.database_mode } else { 'configured' }
                    if ($currentMode -ne $expectedMode -or ($expectedMode -eq 'portable' -and [int]$health.database_port -ne [int]$env:APP_PORTABLE_DB_PORT)) {
                        throw 'Du an dang chay voi cau hinh CSDL khac. Chay DUNG-WEB.cmd roi khoi dong lai.'
                    }
                    $webPort = $candidate; break
                }
        } elseif (-not $freePort) { $freePort = $candidate }
    }
    if (-not $webPort) { $webPort = $freePort }
    if (-not $webPort) { throw 'Cac cong 8080-8090 deu dang duoc su dung.' }
    if (-not (Test-Port $webPort)) {
        $router = Join-Path $projectRoot 'router.php'
        $arguments = "-d upload_max_filesize=3M -d post_max_size=10M -S 127.0.0.1:$webPort `"$router`""
        $webProcess = Start-Process -FilePath $phpExecutable -ArgumentList $arguments -WorkingDirectory $projectRoot -WindowStyle Hidden -RedirectStandardOutput (Join-Path $runtime 'web-out.log') -RedirectStandardError (Join-Path $runtime 'web-error.log') -PassThru
        @{ pid = $webProcess.Id; started = $webProcess.StartTime.ToUniversalTime().ToString('o'); port = $webPort; router = $router } | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $runtime 'web-process.json') -Encoding UTF8
        Wait-Port $webPort
    }
    $url = "http://127.0.0.1:$webPort"
    $health = Invoke-RestMethod -Uri "$url/health.php" -TimeoutSec 5
    if ($health.app -ne 'aha-drivers' -or $health.instance -ne $instance) { throw 'Website tren cong nay khong phai du an hien tai.' }
    $url | Set-Content -LiteralPath (Join-Path $runtime 'url.txt')
    Write-Host "[4/4] San sang: $url" -ForegroundColor Green
    $loginFile = Join-Path $runtime 'login.txt'
    if (Test-Path -LiteralPath $loginFile) { Get-Content -LiteralPath $loginFile -Encoding UTF8 | Write-Host }
    else { Write-Host 'Dung tai khoan admin da tao truoc do.' }
    $driverLoginFile = Join-Path $runtime 'driver-login.txt'
    if (Test-Path -LiteralPath $driverLoginFile) { Write-Host '--- Tai khoan tai xe ---'; Get-Content -LiteralPath $driverLoginFile -Encoding UTF8 | Write-Host }
    if (-not $NoBrowser) { Start-Process $url }
} catch { Write-Host $_.Exception.Message -ForegroundColor Red; exit 1 }
finally {
    if ($ownsLock) { $lock.ReleaseMutex() }
    if ($lock) { $lock.Dispose() }
}
