# Cong cu chay cuc bo. Khong cai dich vu hay thay doi PATH cua Windows.
$packageManifest = Get-Content -LiteralPath (Join-Path $PSScriptRoot 'runtime-packages.json') -Raw -Encoding UTF8 | ConvertFrom-Json
$packageCache = Join-Path $projectRoot '.runtime\packages'
$toolsRoot = Join-Path $env:LOCALAPPDATA 'NguoiVanChuyen\tools'

function Write-Utf8([string]$Path, [string]$Text) {
    [IO.File]::WriteAllText($Path, $Text, (New-Object Text.UTF8Encoding($false)))
}
function Get-Package($Package) {
    New-Item -ItemType Directory -Force -Path $packageCache | Out-Null
    $file = Join-Path $packageCache $Package.file
    if (Test-Path -LiteralPath $file) {
        if ((Get-FileHash -LiteralPath $file -Algorithm SHA256).Hash -eq $Package.sha256) { return $file }
        throw "Goi $($Package.file) sai SHA256. Xoa rieng goi nay trong .runtime/packages roi chay lai."
    }
    Write-Host "Dang tai $($Package.file) tu nha phat hanh..."
    [Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
    $ProgressPreference = 'SilentlyContinue'
    $partial = "$file.download"
    try {
        Invoke-WebRequest -UseBasicParsing -Uri $Package.url -OutFile $partial -TimeoutSec 600
        if ((Get-FileHash -LiteralPath $partial -Algorithm SHA256).Hash -ne $Package.sha256) { throw 'SHA256 khong khop.' }
        Move-Item -LiteralPath $partial -Destination $file -Force
    } catch {
        if (Test-Path -LiteralPath $partial) { Remove-Item -LiteralPath $partial -Force }
        throw "Khong tai duoc goi moi truong. Can Internet lan dau, hoac dung ban ZIP mang di da chuan bi. $($_.Exception.Message)"
    }
    return $file
}
function Save-CppRuntime {
    # Cac DLL Microsoft ky so duoc mang kem de chay tren may chua cai VC++.
    $folder = Join-Path $packageCache 'vc'
    $index = Join-Path $folder 'sha256.json'
    if (Test-Path -LiteralPath $index) { return }
    New-Item -ItemType Directory -Force -Path $folder | Out-Null
    $hashes = @{}
    foreach ($name in @('vcruntime140.dll','vcruntime140_1.dll','msvcp140.dll','msvcp140_1.dll','msvcp140_2.dll','msvcp140_atomic_wait.dll','concrt140.dll')) {
        $source = Join-Path ([Environment]::SystemDirectory) $name
        if (Test-Path -LiteralPath $source) {
            $signature = Get-AuthenticodeSignature -LiteralPath $source
            if ($signature.Status -eq 'Valid' -and $signature.SignerCertificate.Subject -match 'Microsoft') {
                Copy-Item -LiteralPath $source -Destination (Join-Path $folder $name) -Force
                $hashes[$name] = (Get-FileHash -LiteralPath $source -Algorithm SHA256).Hash
            }
        }
    }
    if ($hashes.ContainsKey('vcruntime140.dll') -and $hashes.ContainsKey('msvcp140.dll')) {
        $hashes | ConvertTo-Json | Set-Content -LiteralPath $index -Encoding UTF8
    }
}
function Copy-CppRuntime([string]$Destination) {
    Save-CppRuntime
    $folder = Join-Path $packageCache 'vc'
    $index = Join-Path $folder 'sha256.json'
    if (-not (Test-Path -LiteralPath $index)) { return }
    $hashes = Get-Content -LiteralPath $index -Raw -Encoding UTF8 | ConvertFrom-Json
    foreach ($entry in $hashes.PSObject.Properties) {
        if ($entry.Name -notmatch '^[a-zA-Z0-9_]+\.dll$') { throw 'Ten DLL khong hop le.' }
        $source = Join-Path $folder $entry.Name
        if ((Get-FileHash -LiteralPath $source -Algorithm SHA256).Hash -ne $entry.Value) { throw 'DLL mang kem sai SHA256.' }
        $target = Join-Path $Destination $entry.Name
        if (-not (Test-Path -LiteralPath $target)) { Copy-Item -LiteralPath $source -Destination $target }
    }
}
function Install-CppRuntime {
    $installer = Join-Path $packageCache 'vc_redist.x64.exe'
    if (-not (Test-Path -LiteralPath $installer)) {
        $ProgressPreference = 'SilentlyContinue'
        Invoke-WebRequest -UseBasicParsing -Uri 'https://aka.ms/vs/17/release/vc_redist.x64.exe' -OutFile $installer
    }
    $signature = Get-AuthenticodeSignature -LiteralPath $installer
    if ($signature.Status -ne 'Valid' -or $signature.SignerCertificate.Subject -notmatch 'Microsoft') { throw 'Khong xac minh duoc bo cai VC++ cua Microsoft.' }
    Write-Host 'May thieu Visual C++. Windows co the yeu cau quyen Admin de cai thanh phan nay.'
    $process = Start-Process -FilePath $installer -ArgumentList '/install /quiet /norestart' -Verb RunAs -WindowStyle Hidden -Wait -PassThru
    if ($process.ExitCode -notin @(0,1638,3010)) { throw "Cai VC++ that bai ($($process.ExitCode))." }
    Save-CppRuntime
}
function Prepare-PortableTools {
    if (-not [Environment]::Is64BitOperatingSystem) { throw 'Bo chay nay can Windows 10/11 64-bit.' }
    $phpZip = Get-Package $packageManifest.php
    $mysqlZip = Get-Package $packageManifest.mysql
    New-Item -ItemType Directory -Force -Path $toolsRoot | Out-Null
    $script:portablePhpDir = Join-Path $toolsRoot ([IO.Path]::GetFileNameWithoutExtension($packageManifest.php.file))
    $script:portableMysqlDir = Join-Path $toolsRoot $packageManifest.mysql.directory
    if (-not (Test-Path -LiteralPath (Join-Path $portablePhpDir 'php.exe'))) {
        Write-Host 'Dang giai nen PHP...'
        Expand-Archive -LiteralPath $phpZip -DestinationPath $portablePhpDir -Force
    }
    if (-not (Test-Path -LiteralPath (Join-Path $portableMysqlDir 'bin\mysqld.exe'))) {
        Write-Host 'Dang giai nen MySQL...'
        Expand-Archive -LiteralPath $mysqlZip -DestinationPath $toolsRoot -Force
    }
    Copy-CppRuntime $portablePhpDir
    Copy-CppRuntime (Join-Path $portableMysqlDir 'bin')
    $php = Join-Path $portablePhpDir 'php.exe'
    & $php -n -v | Out-Host
    if ($LASTEXITCODE -ne 0) {
        Install-CppRuntime
        & $php -n -v | Out-Host
        if ($LASTEXITCODE -ne 0) { throw 'PHP khong chay duoc. Kiem tra Windows 64-bit va VC++.' }
    }
    return $php
}
function Start-PortableDatabase([string]$Php, [string]$Instance) {
    $instanceDir = Join-Path $env:LOCALAPPDATA "NguoiVanChuyen\instances\$Instance"
    New-Item -ItemType Directory -Force -Path $instanceDir | Out-Null
    $instanceDir | Set-Content -LiteralPath (Join-Path $runtime 'portable-location.txt') -Encoding UTF8
    $sessions = Join-Path $instanceDir 'sessions'
    New-Item -ItemType Directory -Force -Path $sessions | Out-Null
    $phpIni = Join-Path $instanceDir 'php.ini'
    Write-Utf8 $phpIni @"
[PHP]
extension_dir="$($portablePhpDir.Replace('\','/'))/ext"
extension=pdo_mysql
extension=mbstring
extension=fileinfo
date.timezone=Asia/Bangkok
default_charset=UTF-8
upload_max_filesize=3M
post_max_size=10M
session.save_path="$($sessions.Replace('\','/'))"
display_errors=Off
log_errors=On
error_log="$($instanceDir.Replace('\','/'))/php-error.log"
"@
    $env:PHPRC = $phpIni
    $passwordFile = Join-Path $instanceDir 'db-password.txt'
    if (-not (Test-Path -LiteralPath $passwordFile)) {
        $bytes = New-Object byte[] 24
        $rng = [Security.Cryptography.RandomNumberGenerator]::Create()
        try { $rng.GetBytes($bytes) } finally { $rng.Dispose() }
        Write-Utf8 $passwordFile ([BitConverter]::ToString($bytes).Replace('-','').ToLowerInvariant())
    }
    $password = (Get-Content -LiteralPath $passwordFile -Raw).Trim()
    $data = Join-Path $instanceDir 'data'
    $mysqld = Join-Path $portableMysqlDir 'bin\mysqld.exe'
    if (-not (Test-Path -LiteralPath (Join-Path $data 'mysql'))) {
        if (Test-Path -LiteralPath $data) { throw "Du lieu MySQL khoi tao do dang. Giu nguyen thu muc va xem log: $instanceDir" }
        Write-Host 'Dang khoi tao MySQL rieng cho du an...'
        $initial = Join-Path $instanceDir ('data-initializing-' + [guid]::NewGuid().ToString('N'))
        $p = Start-Process -FilePath $mysqld -ArgumentList "--no-defaults --initialize-insecure --basedir=`"$portableMysqlDir`" --datadir=`"$initial`" --console" -WorkingDirectory $portableMysqlDir -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $instanceDir 'initialize-out.log') -RedirectStandardError (Join-Path $instanceDir 'initialize-error.log')
        $null = $p.Handle
        if (-not $p.WaitForExit(120000) -or $p.ExitCode -ne 0) { throw "Khong khoi tao duoc MySQL. Xem $instanceDir\initialize-error.log" }
        # Chi doi ten thu muc du lieu moi tao trong dung instance nay.
        if (-not ([IO.Path]::GetFullPath($initial).StartsWith([IO.Path]::GetFullPath($instanceDir) + [IO.Path]::DirectorySeparatorChar))) { throw 'Sai duong dan du lieu.' }
        Move-Item -LiteralPath $initial -Destination $data
    }
    $stateFile = Join-Path $runtime 'mysql-process.json'
    $state = $null
    if (Test-Path -LiteralPath $stateFile) { $state = Get-Content -LiteralPath $stateFile -Raw -Encoding UTF8 | ConvertFrom-Json }
    $port = 0
    if ($state) {
        $process = Get-Process -Id $state.pid -ErrorAction SilentlyContinue
        if ($process -and $process.StartTime.ToUniversalTime().Ticks -eq ([datetime]$state.started).ToUniversalTime().Ticks) {
            $command = (Get-CimInstance Win32_Process -Filter "ProcessId=$($state.pid)").CommandLine
            if ($process.ProcessName -eq 'mysqld' -and $command -and $command.Contains([string]$state.config)) { $port = [int]$state.port }
        }
    }
    if (-not $port) {
        foreach ($candidate in 3307..3320) { if (-not (Test-Port $candidate)) { $port = $candidate; break } }
        if (-not $port) { throw 'Khong con cong trong khoang 3307-3320 cho MySQL rieng.' }
        $mysqlIni = Join-Path $instanceDir 'my.ini'
        Write-Utf8 $mysqlIni @"
[mysqld]
basedir="$($portableMysqlDir.Replace('\','/'))"
datadir="$($data.Replace('\','/'))"
port=$port
bind-address=127.0.0.1
mysqlx=0
character-set-server=utf8mb4
collation-server=utf8mb4_unicode_ci
innodb-buffer-pool-size=64M
log-error="$($instanceDir.Replace('\','/'))/mysql-error.log"
[client]
host=127.0.0.1
port=$port
user=root
password=$password
"@
        $process = Start-Process -FilePath $mysqld -ArgumentList "--defaults-file=`"$mysqlIni`" --console" -WorkingDirectory $portableMysqlDir -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $instanceDir 'mysql-out.log') -RedirectStandardError (Join-Path $instanceDir 'mysql-console.log')
        @{pid=$process.Id;started=$process.StartTime.ToUniversalTime().ToString('o');port=$port;config=$mysqlIni;admin=(Join-Path $portableMysqlDir 'bin\mysqladmin.exe');data=$data} | ConvertTo-Json | Set-Content -LiteralPath $stateFile -Encoding UTF8
    }
    Wait-Port $port
    $env:APP_PORTABLE_DB_PORT = [string]$port
    $env:APP_PORTABLE_DB_PASSWORD = $password
    & $Php (Join-Path $PSScriptRoot 'runtime-db.php')
    if ($LASTEXITCODE -ne 0) { throw "MySQL rieng chua san sang. Xem log trong $instanceDir" }
    $instanceDir | Set-Content -LiteralPath (Join-Path $runtime 'portable-location.txt') -Encoding UTF8
    Write-Host "MySQL rieng: 127.0.0.1:$port; du lieu: $data"
}
