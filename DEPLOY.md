# Phone Testing & Cloud Deployment Guide

## Why Vercel Cannot Host This Portal Directly

This application is a stateful **PHP 8 + MariaDB + Local Private File Storage + Python RapidOCR** stack:

- **No native PHP + MariaDB server on Vercel:** Vercel runs stateless serverless functions (no built-in MySQL/MariaDB and no persistent filesystem for private uploaded scans in `deped-medical-v2-data`).
- **4.5 MB payload limit:** Phone camera photos and multi-page lab PDFs routinely exceed Vercel's serverless body cap.
- **Live Python RapidOCR daemon:** `ocr/server.py` runs `rapidocr-onnxruntime` + `pypdfium2` locally on port `8765`, which requires a persistent container or server rather than a short-lived serverless function.

---

## Option 1 (Fastest — 10 Seconds, Free, No Account): Live HTTPS Phone Test via Cloudflare Quick Tunnel

Use this when you want to test **phone rear-camera scanning**, **multi-file RapidOCR extraction**, and the **mobile UI** on your phone right now against your local XAMPP + RapidOCR setup.

1. Make sure **Apache** and **MySQL** are running in **XAMPP Control Panel**.
2. Double-click **`tools\start-phone-preview.bat`** (or run `powershell -ExecutionPolicy Bypass -File tools\start-phone-preview.ps1`).
3. Wait ~3 seconds for Cloudflare to print your live HTTPS link:
   ```text
   https://<random-words>.trycloudflare.com
   ```
4. Open that `https://...` URL on your phone (works over Wi-Fi or mobile data):
   - **Real HTTPS** unlocks the in-browser **"Capture page with camera"** rear-camera scanner on iOS Safari and Android Chrome.
   - **Security:** Traffic passes through `tools/portal-proxy.py`, which strictly blocks `/phpmyadmin` and every folder outside `public/` with HTTP `404`.
   - **Sign-in credentials (practice data):**
     - Employee (Mara Santos): `personnel` / `DepEdRO1@2026`
     - Clinic Nurse (Celia Navarro): `nurse` / `DepEdRO1@2026`
     - Clinic Doctor (Adrian Mercado): `doctor` / `DepEdRO1@2026`
     - ICT Admin (Iris Bautista): `ict` / `DepEdRO1@2026`
5. Press `Ctrl + C` in the preview window when finished to close the temporary HTTPS URL.

---

## Option 2 (Permanent 24/7 HTTPS URL): Deploy to Railway Using the Included `Dockerfile`

Because this repo now includes a full-stack **`Dockerfile`** (Apache + PHP 8.2 + Python RapidOCR + automatic database setup), you can deploy it permanently to **Railway** (or **Render** / **Fly.io** / any Docker VPS) directly from GitHub:

1. Push your latest commit to GitHub (`justinetadifa/MedicalDepEdFinal`).
2. Open [railway.com](https://railway.com) → **New Project** → **Deploy from GitHub Repo** → select **`MedicalDepEdFinal`**.
   - Railway detects `Dockerfile` automatically and builds Apache + PHP 8.2 + Python RapidOCR together.
3. In the same Railway project, click **+ New** → **Database** → **Add MySQL**.
4. Open your Portal service → **Variables** tab and add:
   - `DATABASE_URL` = `${{MySQL.MYSQL_URL}}` (Railway auto-completes this reference)
   - `ALLOW_REMOTE` = `1`
   - `DEMO_MODE` = `true` *(set to `false` when ready for real DepEd employee records)*
5. Open your Portal service → **Volumes** tab → **Add Volume** mounted at:
   - `/var/data/deped-medical-v2-data` *(keeps uploaded scans, ECGs, X-Rays, and avatars persistent across redeploys)*
6. Open **Settings** → **Networking** → **Generate Domain** to get your permanent `https://<your-app>.up.railway.app` URL.
   - On first boot, `docker/init-db.php` automatically creates all tables and seeds the practice accounts with `DepEdRO1@2026`.
