$ErrorActionPreference = "Stop"
$RepoRoot = Split-Path -Parent $PSScriptRoot
$ProxyScript = Join-Path $PSScriptRoot "portal-proxy.py"
$Cloudflared = Join-Path $PSScriptRoot "cloudflared.exe"
$ProxyPort = 8090

function Find-Python {
    $candidates = @(
        "C:\Users\$env:USERNAME\anaconda3\envs\deped-ocr\python.exe",
        "C:\Users\$env:USERNAME\miniconda3\envs\deped-ocr\python.exe",
        (Get-Command python -ErrorAction SilentlyContinue | Select-Object -ExpandProperty Source -ErrorAction SilentlyContinue)
    )
    foreach ($p in $candidates) {
        if ($p -and (Test-Path $p)) { return $p }
    }
    throw "Python was not found. Activate your deped-ocr environment or install Python 3."
}

$Python = Find-Python
Write-Host ""
Write-Host "============================================================" -ForegroundColor Cyan
Write-Host "  DepEd Employee Health Portal - Live HTTPS Phone Preview" -ForegroundColor Cyan
Write-Host "============================================================" -ForegroundColor Cyan

# 1. Verify XAMPP Apache is reachable
try {
    $apacheCheck = Invoke-WebRequest -UseBasicParsing -Uri "http://127.0.0.1/deped-medical-v2/public/" -TimeoutSec 5
    Write-Host "[OK] XAMPP Apache is running (HTTP $($apacheCheck.StatusCode))." -ForegroundColor Green
} catch {
    Write-Host "[ERROR] XAMPP Apache is not reachable on http://127.0.0.1." -ForegroundColor Red
    Write-Host "        Start Apache and MySQL in XAMPP Control Panel first, then re-run." -ForegroundColor Yellow
    exit 1
}

# 2. Ensure RapidOCR daemon is running on 127.0.0.1:8765
$OcrProc = $null
try {
    $ocr = Invoke-RestMethod -Uri "http://127.0.0.1:8765/health" -TimeoutSec 2
    Write-Host "[OK] RapidOCR service is already ready ($($ocr.active_image_engine))." -ForegroundColor Green
} catch {
    Write-Host "[..] Starting local RapidOCR service on http://127.0.0.1:8765..." -ForegroundColor Yellow
    $OcrProc = Start-Process -FilePath $Python -ArgumentList "`"$RepoRoot\ocr\server.py`" --engine auto" -WorkingDirectory $RepoRoot -PassThru -WindowStyle Hidden
    Start-Sleep -Seconds 3
    try {
        $ocr = Invoke-RestMethod -Uri "http://127.0.0.1:8765/health" -TimeoutSec 5
        Write-Host "[OK] RapidOCR service started ($($ocr.active_image_engine))." -ForegroundColor Green
    } catch {
        Write-Host "[WARN] RapidOCR is still warming up or offline; uploads will fall back to manual review until ready." -ForegroundColor Yellow
    }
}

# 3. Ensure official cloudflared.exe is available
if (-not (Test-Path $Cloudflared)) {
    Write-Host "[..] Downloading official Cloudflare Tunnel binary (cloudflared.exe)..." -ForegroundColor Yellow
    Invoke-WebRequest -Uri "https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-windows-amd64.exe" -OutFile $Cloudflared
}

# 4. Launch strict portal-only proxy (blocks /phpmyadmin and everything outside public/)
$ProxyProc = $null
try {
    $null = Invoke-WebRequest -UseBasicParsing -Uri "http://127.0.0.1:$ProxyPort/" -TimeoutSec 1
    Write-Host "[OK] Portal-scoped proxy already listening on 127.0.0.1:$ProxyPort." -ForegroundColor Green
} catch {
    $ProxyProc = Start-Process -FilePath $Python -ArgumentList "`"$ProxyScript`"" -WorkingDirectory $RepoRoot -PassThru -WindowStyle Hidden
    Start-Sleep -Seconds 1
    Write-Host "[OK] Portal-scoped proxy started on 127.0.0.1:$ProxyPort (/phpmyadmin blocked)." -ForegroundColor Green
}

Write-Host ""
Write-Host "[..] Requesting a live HTTPS phone preview URL from Cloudflare..." -ForegroundColor Cyan
Write-Host "     Open the https://*.trycloudflare.com link below on your phone!" -ForegroundColor White
Write-Host "     (Real HTTPS enables live rear-camera capture + RapidOCR extraction.)" -ForegroundColor Gray
Write-Host "     Press Ctrl+C to stop the preview when you finish testing." -ForegroundColor Gray
Write-Host ""

try {
    & $Cloudflared tunnel --url "http://127.0.0.1:$ProxyPort" --no-autoupdate
} finally {
    if ($ProxyProc -and -not $ProxyProc.HasExited) { Stop-Process -Id $ProxyProc.Id -Force -ErrorAction SilentlyContinue }
    if ($OcrProc -and -not $OcrProc.HasExited) { Stop-Process -Id $OcrProc.Id -Force -ErrorAction SilentlyContinue }
}
