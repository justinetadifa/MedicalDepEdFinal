$ErrorActionPreference = "Stop"
$RepoRoot = Split-Path -Parent $PSScriptRoot
$XamppRoot = "C:\xampp"
$PortalUrl = "http://localhost/deped-medical-v2/public/"

function Find-Python {
    $candidates = @(
        "C:\Users\$env:USERNAME\anaconda3\envs\deped-ocr\python.exe",
        "C:\Users\$env:USERNAME\miniconda3\envs\deped-ocr\python.exe",
        (Get-Command python -ErrorAction SilentlyContinue | Select-Object -ExpandProperty Source -ErrorAction SilentlyContinue)
    )
    foreach ($p in $candidates) {
        if ($p -and (Test-Path $p)) { return $p }
    }
    return ""
}

Write-Host ""
Write-Host "============================================================" -ForegroundColor Cyan
Write-Host "  DepEd Employee Health Portal - Instant Local Launcher" -ForegroundColor Cyan
Write-Host "============================================================" -ForegroundColor Cyan

# 1. Start Apache if not already listening on port 80
$apacheRunning = Get-NetTCPConnection -LocalPort 80 -State Listen -ErrorAction SilentlyContinue
if ($apacheRunning) {
    Write-Host "[OK] Apache is already running on port 80." -ForegroundColor Green
} else {
    Write-Host "[..] Starting Apache..." -ForegroundColor Yellow
    Start-Process -FilePath "$XamppRoot\apache\bin\httpd.exe" -WorkingDirectory "$XamppRoot\apache" -WindowStyle Hidden
    for ($i = 0; $i -lt 15; $i++) {
        Start-Sleep -Milliseconds 400
        if (Get-NetTCPConnection -LocalPort 80 -State Listen -ErrorAction SilentlyContinue) { break }
    }
    if (Get-NetTCPConnection -LocalPort 80 -State Listen -ErrorAction SilentlyContinue) {
        Write-Host "[OK] Apache started on port 80." -ForegroundColor Green
    } else {
        Write-Host "[ERROR] Apache failed to start. Check port 80 in XAMPP Control Panel." -ForegroundColor Red
        exit 1
    }
}

# 2. Start MySQL / MariaDB if not already listening on port 3306
$mysqlRunning = Get-NetTCPConnection -LocalPort 3306 -State Listen -ErrorAction SilentlyContinue
if ($mysqlRunning) {
    Write-Host "[OK] MySQL/MariaDB is already running on port 3306." -ForegroundColor Green
} else {
    Write-Host "[..] Starting MySQL/MariaDB..." -ForegroundColor Yellow
    $pidFile = "$XamppRoot\mysql\data\mysql.pid"
    if (Test-Path $pidFile) { Remove-Item $pidFile -Force -ErrorAction SilentlyContinue }
    Start-Process -FilePath "$XamppRoot\mysql\bin\mysqld.exe" -ArgumentList "--defaults-file=`"$XamppRoot\mysql\bin\my.ini`" --standalone" -WorkingDirectory "$XamppRoot\mysql" -WindowStyle Hidden
    for ($i = 0; $i -lt 25; $i++) {
        Start-Sleep -Milliseconds 500
        if (Get-NetTCPConnection -LocalPort 3306 -State Listen -ErrorAction SilentlyContinue) { break }
    }
    if (Get-NetTCPConnection -LocalPort 3306 -State Listen -ErrorAction SilentlyContinue) {
        Write-Host "[OK] MySQL/MariaDB started on port 3306." -ForegroundColor Green
    } else {
        Write-Host "[ERROR] MySQL/MariaDB did not bind to port 3306. Check $XamppRoot\mysql\data\mysql_error.log." -ForegroundColor Red
        exit 1
    }
}

# 3. Start RapidOCR if not already running on 127.0.0.1:8765
$ocrReady = $false
try {
    $ocr = Invoke-RestMethod -Uri "http://127.0.0.1:8765/health" -TimeoutSec 2
    $ocrReady = $true
    Write-Host "[OK] RapidOCR service is already ready ($($ocr.active_image_engine))." -ForegroundColor Green
} catch {}

if (-not $ocrReady) {
    $Python = Find-Python
    if ($Python -ne "") {
        Write-Host "[..] Starting RapidOCR service on http://127.0.0.1:8765..." -ForegroundColor Yellow
        Start-Process -FilePath $Python -ArgumentList "`"$RepoRoot\ocr\server.py`" --engine auto" -WorkingDirectory $RepoRoot -WindowStyle Hidden
        for ($i = 0; $i -lt 15; $i++) {
            Start-Sleep -Milliseconds 500
            try {
                $ocr = Invoke-RestMethod -Uri "http://127.0.0.1:8765/health" -TimeoutSec 2
                $ocrReady = $true
                break
            } catch {}
        }
        if ($ocrReady) {
            Write-Host "[OK] RapidOCR service started ($($ocr.active_image_engine))." -ForegroundColor Green
        } else {
            Write-Host "[WARN] RapidOCR is still warming up; it will be ready in a few seconds." -ForegroundColor Yellow
        }
    } else {
        Write-Host "[WARN] Python (deped-ocr) not found; portal will run in manual-review fallback mode." -ForegroundColor Yellow
    }
}

Write-Host ""
Write-Host "[OK] Opening $PortalUrl ..." -ForegroundColor Cyan
Start-Process $PortalUrl
