param(
    [switch]$Stop,
    [ValidateRange(1, 65535)]
    [int]$Port = 8080,
    [switch]$Lan,
    [switch]$NoFirewall,
    [switch]$NoBrowser,
    [switch]$Background
)

$ErrorActionPreference = 'Stop'
$Root = Split-Path -Parent $PSScriptRoot
$Php = Join-Path $Root 'runtime\php86\php.exe'
$Portable = Test-Path -LiteralPath $Php -PathType Leaf
if (-not $Portable) {
    $Php = (Get-Command php.exe -CommandType Application -ErrorAction SilentlyContinue | Select-Object -First 1).Source
}
$EnvFile = Join-Path $Root '.env'
$StorageDir = Join-Path $Root 'storage'
$LogDir = Join-Path $StorageDir 'logs'
$SessionDir = Join-Path $StorageDir 'sessions'
$PidFile = Join-Path $StorageDir 'server.pid'
$PhpFile = Join-Path $StorageDir 'server.php-path'
$PortFile = Join-Path $StorageDir 'server.port'
$HostFile = Join-Path $StorageDir 'server.host'
$FwFile = Join-Path $StorageDir 'firewall.rule'
$FirewallRuleName = 'ShuttleBook Local LAN Access'
$BindHost = if ($Lan) { '0.0.0.0' } else { '127.0.0.1' }

function Test-IsAdmin {
    return ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
}

function Test-FirewallRuleExists {
    return (@(Get-NetFirewallRule -DisplayName $FirewallRuleName -ErrorAction SilentlyContinue)).Count -gt 0
}

function Enable-ShuttleBookFirewallRule {
    param(
        [int]$TargetPort,
        [string]$ProgramPath
    )

    $description = 'Akses sementara LAN lokal untuk ShuttleBook (otomatis dihapus oleh stop.bat)'
    if (Test-IsAdmin) {
        Remove-NetFirewallRule -DisplayName $FirewallRuleName -ErrorAction SilentlyContinue
        New-NetFirewallRule `
            -DisplayName $FirewallRuleName `
            -Direction Inbound `
            -Action Allow `
            -Protocol TCP `
            -LocalPort $TargetPort `
            -Program $ProgramPath `
            -Profile Any `
            -Enabled True `
            -Description $description | Out-Null
    } else {
        $safeRule = $FirewallRuleName.Replace("'", "''")
        $safeProg = $ProgramPath.Replace("'", "''")
        $safeDesc = $description.Replace("'", "''")
        $fwCmd = "Remove-NetFirewallRule -DisplayName '$safeRule' -ErrorAction SilentlyContinue; New-NetFirewallRule -DisplayName '$safeRule' -Direction Inbound -Action Allow -Protocol TCP -LocalPort $TargetPort -Program '$safeProg' -Profile Any -Enabled True -Description '$safeDesc' | Out-Null"
        $bytes = [System.Text.Encoding]::Unicode.GetBytes($fwCmd)
        $encoded = [Convert]::ToBase64String($bytes)
        Write-Host "[INFO] Meminta izin Administrator (UAC) untuk membuka port TCP $TargetPort khusus ShuttleBook di Windows Firewall..." -ForegroundColor Yellow
        try {
            Start-Process `
                -FilePath 'powershell.exe' `
                -ArgumentList @('-NoProfile', '-ExecutionPolicy', 'Bypass', '-EncodedCommand', $encoded) `
                -Verb RunAs `
                -WindowStyle Hidden `
                -Wait `
                -PassThru | Out-Null
        } catch [System.ComponentModel.Win32Exception] {
            Write-Host "[PERINGATAN] Izin UAC dibatalkan; aturan Windows Firewall belum ditambahkan." -ForegroundColor Yellow
        }
    }

    if (Test-FirewallRuleExists) {
        Set-Content -Path $FwFile -Value $FirewallRuleName -Encoding ASCII
        return $true
    }
    return $false
}

function Get-LanEndpoints {
    param([int]$TargetPort)
    $list = @()
    $configs = Get-NetIPConfiguration -ErrorAction SilentlyContinue | Where-Object {
        $_.NetAdapter -ne $null -and $_.NetAdapter.Status -eq 'Up' -and $_.IPv4Address -ne $null
    }
    foreach ($cfg in $configs) {
        $hasGw = ($null -ne $cfg.IPv4DefaultGateway)
        foreach ($addr in $cfg.IPv4Address) {
            $ip = $addr.IPAddress
            if ($ip -and $ip -notlike '127.*' -and $ip -notlike '169.254.*') {
                $list += [PSCustomObject]@{
                    Interface  = $cfg.InterfaceAlias
                    IP         = $ip
                    Url        = "http://$($ip):$TargetPort"
                    HasGateway = $hasGw
                }
            }
        }
    }
    return @($list | Sort-Object -Property @{ Expression = { -not $_.HasGateway } }, Interface, IP)
}

function Get-ListenerHost {
    param([int]$ProcessId)
    $conns = @(Get-NetTCPConnection -OwningProcess $ProcessId -State Listen -ErrorAction SilentlyContinue)
    foreach ($c in $conns) {
        if ($c.LocalAddress -in @('0.0.0.0', '::')) {
            return '0.0.0.0'
        }
    }
    foreach ($c in $conns) {
        if ($c.LocalAddress -in @('127.0.0.1', '::1')) {
            return '127.0.0.1'
        }
    }
    if (Test-Path $HostFile) {
        $saved = (Get-Content $HostFile -ErrorAction SilentlyContinue | Select-Object -First 1).Trim()
        if ($saved) {
            return $saved
        }
    }
    return '127.0.0.1'
}

# Hentikan hanya server PHP dengan identitas proses dan lokasi router proyek yang cocok.
if ($Stop) {
    if (Test-Path $PidFile) {
        $rawPid = (Get-Content $PidFile -ErrorAction SilentlyContinue | Select-Object -First 1).Trim()
        if ($rawPid -match '^\d+$') {
            $proc = Get-Process -Id ([int]$rawPid) -ErrorAction SilentlyContinue
            $details = Get-CimInstance Win32_Process -Filter "ProcessId=$rawPid" -ErrorAction SilentlyContinue
            $expectedPhp = if (Test-Path -LiteralPath $PhpFile) { Get-Content -LiteralPath $PhpFile -TotalCount 1 } else { $Php }
            $expectedRouter = Join-Path $Root 'public\router.php'
            if ($proc -and $details.Name -eq 'php.exe' -and $details.ExecutablePath -eq $expectedPhp -and $details.CommandLine -like '* -S *' -and
                $details.CommandLine.TrimEnd().TrimEnd('"').EndsWith($expectedRouter, [StringComparison]::OrdinalIgnoreCase)) {
                Stop-Process -Id $proc.Id -Force -ErrorAction Stop
                for ($w = 0; $w -lt 30; $w++) {
                    if ($proc.HasExited) { break }
                    Start-Sleep -Milliseconds 100
                }
                if (-not $proc.HasExited) { throw "Server masih berjalan. Coba lagi." }
                Write-Host "[OK] Server ShuttleBook (PID $($proc.Id)) berhasil dihentikan." -ForegroundColor Green
            } else {
                Write-Host "[INFO] Proses PID $rawPid bukan proses PHP aktif ShuttleBook; membersihkan berkas status." -ForegroundColor Yellow
            }
        }
        Remove-Item $PidFile -Force -ErrorAction SilentlyContinue
    } else {
        Write-Host "[INFO] Server ShuttleBook tidak tercatat sedang berjalan."
    }

    Remove-Item $PortFile -Force -ErrorAction SilentlyContinue
    Remove-Item -LiteralPath $PhpFile -Force -ErrorAction SilentlyContinue
    Remove-Item $HostFile -Force -ErrorAction SilentlyContinue

    if (-not $NoFirewall -and (Test-Path $FwFile)) {
        if (Test-FirewallRuleExists) {
            if (Test-IsAdmin) {
                Remove-NetFirewallRule -DisplayName $FirewallRuleName -ErrorAction SilentlyContinue
            } else {
                $safeRule = $FirewallRuleName.Replace("'", "''")
                $rmCmd = "Remove-NetFirewallRule -DisplayName '$safeRule' -ErrorAction SilentlyContinue"
                $bytes = [System.Text.Encoding]::Unicode.GetBytes($rmCmd)
                $encoded = [Convert]::ToBase64String($bytes)
                Write-Host "[INFO] Meminta izin Administrator (UAC) untuk menghapus aturan sementara Windows Firewall..." -ForegroundColor Yellow
                try {
                    Start-Process `
                        -FilePath 'powershell.exe' `
                        -ArgumentList @('-NoProfile', '-ExecutionPolicy', 'Bypass', '-EncodedCommand', $encoded) `
                        -Verb RunAs `
                        -WindowStyle Hidden `
                        -Wait `
                        -PassThru | Out-Null
                } catch [System.ComponentModel.Win32Exception] {
                    Write-Host "[PERINGATAN] Izin UAC dibatalkan oleh pengguna." -ForegroundColor Yellow
                }
            }

            if (Test-FirewallRuleExists) {
                Write-Host "[PERINGATAN] Aturan Windows Firewall '$FirewallRuleName' masih aktif. Jalankan stop.bat lagi dan setujui permintaan UAC untuk menghapusnya." -ForegroundColor Red
                exit 1
            } else {
                Remove-Item $FwFile -Force -ErrorAction SilentlyContinue
                Write-Host "[OK] Aturan Windows Firewall '$FirewallRuleName' telah dihapus bersih." -ForegroundColor Green
            }
        } else {
            Remove-Item $FwFile -Force -ErrorAction SilentlyContinue
            Write-Host "[OK] Tidak ada aturan firewall sementara ShuttleBook yang tersisa." -ForegroundColor Green
        }
    }

    Write-Host "[SELESAI] Pemeriksaan server ShuttleBook selesai." -ForegroundColor Cyan
    exit 0
}

if (-not $Php) {
    throw "PHP tidak ditemukan. Tambahkan php.exe ke PATH atau siapkan runtime\php86\php.exe."
}
if (-not (Test-Path -LiteralPath (Join-Path $Root 'vendor\autoload.php'))) {
    throw "Dependensi belum terpasang. Jalankan composer install dari folder proyek."
}
if (-not (Test-Path -LiteralPath $EnvFile)) {
    throw "Salin .env.example ke .env dan atur koneksi MySQL sesuai README.md."
}

New-Item -ItemType Directory -Force -Path $LogDir | Out-Null
New-Item -ItemType Directory -Force -Path $SessionDir | Out-Null
$RuntimeArgs = @('-d', 'opcache.enable=0', '-d', 'opcache.enable_cli=0')
if ($Portable) {
    $PhpDir = Split-Path -Parent $Php
    $CaBundle = Join-Path $PhpDir 'extras\ssl\cacert.pem'
    $RuntimeArgs += @('-c', (Join-Path $PhpDir 'php.ini'), '-d', "extension_dir=$PhpDir\ext")
    if (Test-Path -LiteralPath $CaBundle) {
        $RuntimeArgs += @('-d', "curl.cainfo=$CaBundle", '-d', "openssl.cafile=$CaBundle")
    }
}

# Periksa apakah server ShuttleBook dari folder ini sudah berjalan.
if (Test-Path $PidFile) {
    $existingPid = (Get-Content $PidFile -ErrorAction SilentlyContinue | Select-Object -First 1).Trim()
    if ($existingPid -match '^\d+$') {
        $proc = Get-Process -Id ([int]$existingPid) -ErrorAction SilentlyContinue
        $details = Get-CimInstance Win32_Process -Filter "ProcessId=$existingPid" -ErrorAction SilentlyContinue
        if ($proc -and $details.ExecutablePath -eq $Php -and $details.CommandLine -like '* -S *' -and
            $details.CommandLine.TrimEnd().TrimEnd('"').EndsWith((Join-Path $Root 'public\router.php'), [StringComparison]::OrdinalIgnoreCase)) {
            $savedPort = if (Test-Path $PortFile) { (Get-Content $PortFile -ErrorAction SilentlyContinue | Select-Object -First 1).Trim() } else { "$Port" }
            $existingHost = Get-ListenerHost -ProcessId $proc.Id

            if ($Lan -and $existingHost -ne '0.0.0.0') {
                Write-Host "[INFO] Server lama hanya aktif di 127.0.0.1; memulai ulang di 0.0.0.0 agar dapat diakses jaringan lokal..." -ForegroundColor Yellow
                Stop-Process -Id $proc.Id -Force -ErrorAction SilentlyContinue
                for ($w = 0; $w -lt 30; $w++) {
                    if ($proc.HasExited) { break }
                    Start-Sleep -Milliseconds 100
                }
                Remove-Item $PidFile -Force -ErrorAction SilentlyContinue
                Remove-Item $PortFile -Force -ErrorAction SilentlyContinue
                Remove-Item $HostFile -Force -ErrorAction SilentlyContinue
                Start-Sleep -Milliseconds 150
            } else {
                $activeUrl = "http://127.0.0.1:$savedPort"
                $fwReady = $false
                if ($existingHost -eq '0.0.0.0') {
                    if ($Lan -and -not $NoFirewall -and -not (Test-FirewallRuleExists)) {
                        $fwReady = Enable-ShuttleBookFirewallRule -TargetPort ([int]$savedPort) -ProgramPath $Php
                    } else {
                        $fwReady = Test-FirewallRuleExists
                    }
                }
                Write-Host ""
                Write-Host "=====================================================" -ForegroundColor Cyan
                Write-Host "  ShuttleBook sudah berjalan (PID $existingPid)" -ForegroundColor Green
                Write-Host "  URL Localhost (Anda)   : $activeUrl" -ForegroundColor Green
                if ($existingHost -eq '0.0.0.0') {
                    $lanEps = Get-LanEndpoints -TargetPort ([int]$savedPort)
                    foreach ($ep in $lanEps) {
                        $lbl = if ($ep.HasGateway) { "URL LAN / Wi-Fi (Teman)" } else { "URL Jaringan Lain      " }
                        Write-Host ("  $lbl : $($ep.Url)  [$($ep.Interface)]") -ForegroundColor Cyan
                    }
                    if ($fwReady) {
                        Write-Host "  Windows Firewall       : Aktif sementara (TCP $savedPort, Aturan: $FirewallRuleName)" -ForegroundColor Green
                    } else {
                        Write-Host "  Windows Firewall       : BELUM AKTIF (akses dari perangkat lain bisa terblokir)" -ForegroundColor Yellow
                    }
                }
                Write-Host "  Akun Admin Demo        : admin_sb / password" -ForegroundColor Yellow
                Write-Host "  Akun Penyewa Demo      : rizky_r, fajar_n, nadia_p, salsa_a / password" -ForegroundColor Yellow
                Write-Host "  Hentikan & Bersihkan   : stop.bat"
                Write-Host "=====================================================" -ForegroundColor Cyan
                Write-Host ""
                if (-not $NoBrowser -and -not $Background) {
                    Start-Process $activeUrl
                }
                exit 0
            }
        }
    }
    Remove-Item $PidFile -Force -ErrorAction SilentlyContinue
    Remove-Item $PortFile -Force -ErrorAction SilentlyContinue
    Remove-Item $HostFile -Force -ErrorAction SilentlyContinue
}

# Periksa koneksi MySQL melalui bootstrap.php.
Push-Location $Root
try {
    $dbCheckScript = @'
<?php
require getcwd() . '/bootstrap.php';
try {
    $pdo = \ShuttleBook\Infrastructure\Database::connect();
    $pdo->query('SELECT 1');
    echo "DB_OK\n";
    exit(0);
} catch (\Throwable $e) {
    echo $e->getMessage() . "\n";
    exit(1);
}
'@
    $dbOut = $dbCheckScript | & $Php @RuntimeArgs 2>&1
    if ($LASTEXITCODE -ne 0) {
        Write-Error "Koneksi database MySQL gagal. Pastikan layanan MySQL berjalan dan kredensial .env benar. Detail: $dbOut"
        exit 1
    }
} finally {
    Pop-Location
}

function Test-PortAvailable {
    param([int]$CandidatePort)
    if ($CandidatePort -in @(8006, 8086)) {
        return $false
    }
    try {
        $listenerLoop = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Loopback, $CandidatePort)
        $listenerLoop.Start()
        $listenerLoop.Stop()
        if ($Lan) {
            $listenerAny = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Any, $CandidatePort)
            $listenerAny.Start()
            $listenerAny.Stop()
        }
        return $true
    } catch {
        return $false
    }
}

$SelectedPort = $Port
while (-not (Test-PortAvailable -CandidatePort $SelectedPort)) {
    $SelectedPort++
    if ($SelectedPort -gt 65535 -or $SelectedPort -gt ($Port + 99)) {
        Write-Error "Tidak ditemukan port yang tersedia di rentang $Port..$($Port + 99)."
        exit 1
    }
}

$PublicDir = Join-Path $Root 'public'
$RouterFile = Join-Path $PublicDir 'router.php'
$OutLog = Join-Path $LogDir 'server.out.log'
$ErrLog = Join-Path $LogDir 'server.err.log'

$ServerArgs = $RuntimeArgs + @('-d', "session.save_path=$SessionDir", '-S', "${BindHost}:$SelectedPort", '-t', $PublicDir, $RouterFile)
$QuotedArgs = $ServerArgs | ForEach-Object { if ($_ -match '\s') { '"' + $_ + '"' } else { $_ } }
$proc = Start-Process -FilePath $Php `
    -ArgumentList $QuotedArgs `
    -WorkingDirectory $Root `
    -WindowStyle Hidden `
    -RedirectStandardOutput $OutLog `
    -RedirectStandardError $ErrLog `
    -PassThru

Set-Content -LiteralPath $PhpFile -Value $Php -Encoding UTF8
Set-Content -Path $PidFile -Value $proc.Id -Encoding ASCII
Set-Content -Path $PortFile -Value "$SelectedPort" -Encoding ASCII
Set-Content -Path $HostFile -Value $BindHost -Encoding ASCII

$BaseUrl = "http://127.0.0.1:$SelectedPort"
$Ready = $false
for ($i = 0; $i -lt 40; $i++) {
    Start-Sleep -Milliseconds 200
    if ($proc.HasExited) {
        break
    }
    try {
        $resp = Invoke-WebRequest -Uri "$BaseUrl/login" -UseBasicParsing -TimeoutSec 2
        if ($resp.StatusCode -eq 200) {
            $Ready = $true
            break
        }
    } catch {
        # Tunggu hingga server siap.
    }
}

if (-not $Ready) {
    Write-Host "[ERROR] Server gagal merespons di $BaseUrl/login" -ForegroundColor Red
    if (-not $proc.HasExited) {
        Stop-Process -Id $proc.Id -Force -ErrorAction SilentlyContinue
    }
    Remove-Item $PidFile -Force -ErrorAction SilentlyContinue
    Remove-Item $PortFile -Force -ErrorAction SilentlyContinue
    Remove-Item $HostFile -Force -ErrorAction SilentlyContinue
    if (Test-Path $ErrLog) {
        Get-Content $ErrLog -Tail 20 | Write-Host
    }
    exit 1
}

$fwActive = $false
if ($Lan) {
    if (-not $NoFirewall) {
        $fwActive = Enable-ShuttleBookFirewallRule -TargetPort $SelectedPort -ProgramPath $Php
    } else {
        $fwActive = Test-FirewallRuleExists
    }
}

Write-Host ""
Write-Host "=====================================================" -ForegroundColor Cyan
Write-Host "  URL Localhost (Anda)   : $BaseUrl" -ForegroundColor Green
if ($Lan) {
    $lanEndpoints = Get-LanEndpoints -TargetPort $SelectedPort
    if ($lanEndpoints.Count -gt 0) {
        foreach ($ep in $lanEndpoints) {
            $lbl = if ($ep.HasGateway) { "URL LAN / Wi-Fi (Teman)" } else { "URL Jaringan Lain      " }
            Write-Host ("  $lbl : $($ep.Url)  [$($ep.Interface)]") -ForegroundColor Cyan
        }
    } else {
        Write-Host "  URL LAN / Wi-Fi (Teman): Tidak ditemukan IPv4 LAN aktif (periksa koneksi Wi-Fi)" -ForegroundColor Yellow
    }
    if ($fwActive) {
        Write-Host "  Windows Firewall       : Aktif sementara (TCP $SelectedPort, Aturan: $FirewallRuleName)" -ForegroundColor Green
    } else {
        Write-Host "  Windows Firewall       : BELUM AKTIF (akses perangkat lain bisa terblokir)" -ForegroundColor Yellow
    }
    Write-Host "  Database MySQL         : Launcher tidak membuka port MySQL"
}
Write-Host "  PID Server             : $($proc.Id)"
Write-Host "  Versi PHP              : $((& $Php -r 'echo PHP_VERSION;'))"
Write-Host "  Akun Admin Demo        : admin_sb / password" -ForegroundColor Yellow
Write-Host "  Akun Penyewa Demo      : rizky_r, fajar_n, nadia_p, salsa_a / password" -ForegroundColor Yellow
Write-Host "  Hentikan & Bersihkan   : stop.bat"
Write-Host "=====================================================" -ForegroundColor Cyan
Write-Host ""

if (-not $NoBrowser -and -not $Background) {
    Start-Process $BaseUrl
}
