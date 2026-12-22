"use strict";

/**
 * Client-side controller for the DepEd RO I Employee Health Portal.
 * Runs under strict CSP (no inline scripts or inline style mutations).
 *
 * Major sections:
 * - Scan progress overlay ([data-scan-stage])
 * - Clinic review row editor & double-submit locks ([data-once-form])
 * - Multi-file lab/imaging upload queue, camera capture/retake, and base64 fallback
 * - Sign-in, OTP verification, password strength/visibility, and ICT form controls
 * - Consultation request form (conditional panels, exclusive None, red-flag alerts)
 * - Digital ECG waveform canvas & Radiology lightbox pan/zoom/invert controls
 * - Daily BP Rounds camera/upload, zoomable canvas spotlight, and employee picker
 * - Clinic Ctrl+K quick-jump search, unsaved-form guard, and print triggers
 */

const MAX_UPLOAD_BYTES = 8 * 1024 * 1024;
const ALLOWED_MIME = new Set(["application/pdf", "image/jpeg", "image/png"]);
const ALLOWED_EXT = /\.(?:pdf|jpe?g|png)$/i;

// --- 0. Shared Animated Mascot Scanning Stage Controller ([data-scan-stage]) ---
// Displays the waving, jumping DepEd mascot + live scanned thumbnail while RapidOCR runs,
// then triggers a victory jump + real extracted word chips before seamlessly proceeding.
const portalScanStage = (() => {
    const overlay = document.querySelector("[data-scan-stage]");
    if (!overlay) {
        return {
            start() {},
            setUploadFraction() {},
            setPage() {},
            celebrate(opts) {
                if (opts && opts.redirectUrl) {
                    window.location.assign(opts.redirectUrl);
                }
            },
            close() {},
        };
    }
    const card = overlay.querySelector("[data-scan-card]");
    const pillText = overlay.querySelector("[data-scan-pill-text]");
    const pctEl = overlay.querySelector("[data-scan-pct]");
    const meter = overlay.querySelector("[data-scan-meter]");
    const titleEl = overlay.querySelector("[data-scan-title]");
    const subEl = overlay.querySelector("[data-scan-sub]");
    const docWrap = overlay.querySelector("[data-scan-doc-wrap]");
    const docImg = overlay.querySelector("[data-scan-doc-img]");
    const tokensEl = overlay.querySelector("[data-scan-tokens]");
    const stepEls = Array.from(overlay.querySelectorAll("[data-scan-step]"));
    const footEl = overlay.querySelector("[data-scan-foot]");
    const goBtn = overlay.querySelector("[data-scan-go]");
    const mascotEl = overlay.querySelector(".mscan-mascot");

    const SUB_MESSAGES = {
        intake: [
            "Uploading your scan securely…",
            "Checking photo clarity & page layout…",
            "Reading headings, values, and units…",
            "Organizing extracted words into fields…",
        ],
        bp: [
            "Uploading BP round sheet…",
            "Detecting division & office headings…",
            "Reading systolic & diastolic pairs…",
            "Matching employees to the RO I roster…",
        ],
    };

    let currentPct = 0;
    let glideTimer = 0;
    let msgTimer = 0;
    let navTimer = 0;
    let msgIdx = 0;
    let activeMode = "intake";
    let ownedThumbUrl = "";
    let customSubLocked = false;

    function clearTimers() {
        window.clearInterval(glideTimer);
        window.clearInterval(msgTimer);
        window.clearTimeout(navTimer);
        glideTimer = 0;
        msgTimer = 0;
        navTimer = 0;
    }

    function releaseOwnedThumb() {
        if (ownedThumbUrl) {
            URL.revokeObjectURL(ownedThumbUrl);
            ownedThumbUrl = "";
        }
    }

    function setSteps(activeIndex, allDone = false) {
        stepEls.forEach((el, idx) => {
            el.classList.toggle("is-done", allDone || idx < activeIndex);
            el.classList.toggle("is-active", !allDone && idx === activeIndex);
        });
    }

    function applyPct(val) {
        const clamped = Math.max(0, Math.min(100, Math.round(val)));
        currentPct = clamped;
        if (pctEl) pctEl.textContent = clamped + "%";
        if (meter) meter.value = clamped;
        if (clamped >= 100) {
            setSteps(2, true);
        } else if (clamped >= 38) {
            setSteps(1, false);
        } else {
            setSteps(0, false);
        }
    }

    function setThumb(thumbUrl, fileOrBlob) {
        releaseOwnedThumb();
        let src = thumbUrl || "";
        if (!src && fileOrBlob && /^image\//i.test(fileOrBlob.type || "")) {
            try {
                ownedThumbUrl = URL.createObjectURL(fileOrBlob);
                src = ownedThumbUrl;
            } catch {
                src = "";
            }
        }
        if (docWrap && docImg) {
            if (src) {
                docImg.src = src;
                docWrap.hidden = false;
            } else {
                docImg.removeAttribute("src");
                docWrap.hidden = true;
            }
        }
    }

    function start(opts = {}) {
        clearTimers();
        activeMode = opts.mode === "bp" ? "bp" : "intake";
        msgIdx = 0;
        customSubLocked = false;

        if (card) {
            card.classList.remove("is-celebrating");
            card.classList.add("is-scanning");
        }
        if (pillText) {
            pillText.textContent = opts.pill || (activeMode === "bp" ? "Daily BP Rounds" : "RapidOCR Scan");
        }
        if (titleEl) {
            titleEl.textContent = opts.title || (activeMode === "bp" ? "Reading BP sheet…" : "Scanning your report…");
        }
        const pool = SUB_MESSAGES[activeMode];
        if (subEl) {
            subEl.textContent = opts.sub || pool[0];
        }
        if (tokensEl) {
            tokensEl.replaceChildren();
            tokensEl.hidden = true;
        }
        if (footEl) footEl.hidden = true;
        setThumb(opts.thumbUrl || "", opts.file || null);

        applyPct(8);
        overlay.hidden = false;
        document.body.classList.add("mscan-open");

        // Trigger a fresh playful wave right on open
        if (mascotEl) {
            mascotEl.classList.remove("is-victory");
        }

        // Smoothly glide progress during server OCR so the bar never feels stuck at 85%
        glideTimer = window.setInterval(() => {
            if (currentPct < 95) {
                const step = currentPct < 45 ? 3.2 : (currentPct < 75 ? 2.4 : (currentPct < 88 ? 1.3 : 0.6));
                applyPct(Math.min(95, currentPct + step));
            }
        }, 190);

        msgTimer = window.setInterval(() => {
            if (customSubLocked || !subEl) return;
            msgIdx = Math.min(pool.length - 1, msgIdx + 1);
            subEl.textContent = pool[msgIdx];
        }, 1350);
    }

    function setUploadFraction(frac, pageIndex = 0, totalPages = 1) {
        const clampedFrac = Math.max(0, Math.min(1, Number(frac) || 0));
        const pageStart = (pageIndex / Math.max(1, totalPages)) * 90;
        const pageSpan = (1 / Math.max(1, totalPages)) * 90;
        // Upload accounts for first 45% of each page's slice; server OCR glides through the rest
        const target = Math.min(94, Math.round(pageStart + clampedFrac * pageSpan * 0.48));
        if (target > currentPct) {
            applyPct(target);
        }
    }

    function setPage(pageIndex, totalPages, fileName, thumbUrl, fileOrBlob) {
        if (totalPages > 1) {
            customSubLocked = true;
            if (pillText) pillText.textContent = `Page ${pageIndex + 1} of ${totalPages}`;
            if (titleEl) titleEl.textContent = "Reading page " + (pageIndex + 1) + "…";
            if (subEl) subEl.textContent = fileName ? ("Extracting text from " + fileName) : "Running OCR extraction…";
        }
        if (thumbUrl || fileOrBlob) {
            setThumb(thumbUrl || "", fileOrBlob || null);
        }
    }

    function celebrate(opts = {}) {
        clearTimers();
        applyPct(100);
        if (card) {
            card.classList.remove("is-scanning");
            card.classList.add("is-celebrating");
        }
        if (mascotEl) {
            mascotEl.classList.remove("is-victory");
            void mascotEl.offsetWidth;
            mascotEl.classList.add("is-victory");
        }
        if (pillText) pillText.textContent = opts.pill || "Extraction complete";
        if (titleEl) titleEl.textContent = opts.title || "All set!";
        if (subEl) subEl.textContent = opts.sub || (opts.redirectUrl ? "Opening your extracted results…" : "Your files are ready below.");

        if (tokensEl) {
            tokensEl.replaceChildren();
            const chips = Array.isArray(opts.chips) ? opts.chips.filter(Boolean).slice(0, 5) : [];
            if (chips.length) {
                chips.forEach((txt, idx) => {
                    const chip = document.createElement("span");
                    chip.className = "mscan-chip is-c" + idx;
                    chip.textContent = String(txt);
                    tokensEl.append(chip);
                });
                tokensEl.hidden = false;
            } else {
                tokensEl.hidden = true;
            }
        }

        if (opts.redirectUrl) {
            if (goBtn) {
                goBtn.href = opts.redirectUrl;
                goBtn.textContent = opts.ctaLabel || "Open results now →";
            }
            if (footEl) footEl.hidden = false;
            const delay = typeof opts.delayMs === "number" ? opts.delayMs : 1150;
            navTimer = window.setTimeout(() => {
                window.location.assign(opts.redirectUrl);
            }, delay);
        } else {
            if (footEl) footEl.hidden = true;
            const closeDelay = typeof opts.autoCloseMs === "number" ? opts.autoCloseMs : 1250;
            navTimer = window.setTimeout(() => {
                close();
            }, closeDelay);
        }
    }

    function close() {
        clearTimers();
        releaseOwnedThumb();
        overlay.hidden = true;
        document.body.classList.remove("mscan-open");
        if (card) card.classList.remove("is-scanning", "is-celebrating");
        if (mascotEl) mascotEl.classList.remove("is-victory");
    }

    window.addEventListener("pageshow", close);

    return { start, setUploadFraction, setPage, celebrate, close };
})();

// --- 1. Editable laboratory test rows (review screen) ---
const rows = document.querySelector("[data-test-rows]");
const addResult = document.querySelector("[data-add-row]");
if (rows && addResult) {
    const rowTemplate = document.querySelector("#result-row-template");
    addResult.addEventListener("click", () => {
        if (rows.children.length < 40) {
            rows.append(rowTemplate.content.cloneNode(true));
            rows.lastElementChild.querySelector("input").focus();
        }
        addResult.disabled = rows.children.length >= 40;
    });
    rows.addEventListener("click", event => {
        if (!(event.target instanceof HTMLElement)) {
            return;
        }
        const toggleBtn = event.target.closest("[data-toggle-extras]");
        if (toggleBtn instanceof HTMLButtonElement) {
            const extras = toggleBtn.closest(".result-row")?.querySelector("[data-row-extras]");
            if (extras) {
                const opening = extras.hidden;
                extras.hidden = !opening;
                toggleBtn.setAttribute("aria-expanded", opening ? "true" : "false");
            }
            return;
        }
        if (!event.target.matches("[data-remove-row]")) {
            return;
        }
        const resultRow = event.target.closest(".result-row");
        if (rows.children.length === 1) {
            resultRow.querySelectorAll("input, select").forEach(field => {
                field.value = "";
                field.classList.remove("needs-check");
            });
        } else {
            resultRow.remove();
        }
        addResult.disabled = false;
    });
}

document.querySelectorAll(".needs-check").forEach(input => {
    input.addEventListener("input", () => {
        if (input.value.trim() !== "") {
            input.classList.remove("needs-check");
        }
    });
});

// --- 2. Prevent duplicate submissions on manual entry, sample load, paper receipt, and review forms ---
// Note: we copy event.submitter (e.g. name="approve" value="1") into a hidden input and disable buttons
// on the next tick so browsers never omit the clicked button's name/value from the POST payload.
document.querySelectorAll("form[data-once-form]").forEach(form => {
    let locked = false;
    form.addEventListener("submit", event => {
        if (locked) {
            event.preventDefault();
            return;
        }
        locked = true;
        const submitter = event.submitter;
        if (submitter instanceof HTMLButtonElement && submitter.name) {
            const hidden = document.createElement("input");
            hidden.type = "hidden";
            hidden.name = submitter.name;
            hidden.value = submitter.value;
            form.append(hidden);
        }
        window.setTimeout(() => {
            form.querySelectorAll("button[type=submit]").forEach(btn => { btn.disabled = true; });
        }, 0);
    });
    window.addEventListener("pageshow", () => {
        locked = false;
        form.querySelectorAll("button[type=submit]").forEach(btn => { btn.disabled = false; });
    });
});

// --- 3. Multi-file batch scan upload, full-screen mobile camera scanner & reliable RapidOCR extraction ---
const upload = document.querySelector("[data-upload-form]");
if (upload) {
    const panel = upload.querySelector("[data-camera-panel]");
    const liveStage = upload.querySelector('[data-camera-stage="live"]');
    const reviewStage = upload.querySelector('[data-camera-stage="review"]');
    const list = upload.querySelector("[data-camera-list]");
    const view = upload.querySelector("[data-camera-view]");
    const flashLayer = upload.querySelector("[data-camera-flash]");
    const statusPill = upload.querySelector("[data-camera-status-pill]");
    const camErrorBox = upload.querySelector("[data-camera-error]");
    const camErrorTitle = upload.querySelector("[data-camera-error-title]");
    const camErrorCopy = upload.querySelector("[data-camera-error-copy]");
    const camThumbWrap = upload.querySelector("[data-camera-thumb-wrap]");
    const camThumbImg = upload.querySelector("[data-camera-thumb-img]");
    const camThumbBadge = upload.querySelector("[data-camera-thumb-badge]");
    const camAltNative = upload.querySelector("[data-cam-alt-native]");
    const camAltFiles = upload.querySelector("[data-cam-alt-files]");
    const camDoneUpload = upload.querySelector("[data-camera-done-upload]");
    const shotImg = upload.querySelector("[data-camera-shot-img]");
    const shotMeta = upload.querySelector("[data-camera-shot-meta]");
    const shotRetakeBtns = Array.from(upload.querySelectorAll("[data-shot-retake]"));
    const shotAddMoreBtn = upload.querySelector("[data-shot-add-more]");
    const shotUploadBtn = upload.querySelector("[data-shot-upload]");
    const nativeCamInput = upload.querySelector("[data-native-camera-input]");
    const nativeCamBtns = Array.from(upload.querySelectorAll("[data-native-camera-btn]"));
    const camFilesBtns = Array.from(upload.querySelectorAll("[data-camera-files-btn]"));
    const closeBtns = Array.from(upload.querySelectorAll("[data-camera-close]"));

    const status = upload.querySelector("[data-camera-message]");
    const open = upload.querySelector("[data-camera-open]");
    const uploadTrigger = upload.querySelector("[data-upload-trigger]");
    const captureBtn = upload.querySelector("[data-capture]");
    const fileSummary = upload.querySelector("[data-file-summary]");
    const submitRow = upload.querySelector("[data-submit-row]");
    const submit = upload.querySelector("[data-submit-report]") || upload.querySelector("button[type=submit]");
    const file = upload.querySelector('input[name="report_files[]"]') || upload.querySelector("input[type=file]:not([data-native-camera-input])");
    const dropzone = upload.querySelector("[data-batch-dropzone]");
    const queueWrap = upload.querySelector("[data-batch-queue-wrap]");
    const queueList = upload.querySelector("[data-batch-queue]");
    const queueCount = upload.querySelector("[data-batch-queue-count]");
    const clearQueueBtn = upload.querySelector("[data-batch-clear]");
    const progressBox = upload.querySelector("[data-batch-progress]");
    const progressLabel = upload.querySelector("[data-batch-progress-label]");
    const progressPct = upload.querySelector("[data-batch-progress-pct]");
    const progressBar = upload.querySelector("[data-batch-progress-bar]");
    const summaryBox = upload.querySelector("[data-batch-summary]");
    const typeCards = Array.from(upload.querySelectorAll("[data-type-card]"));
    const apeYearInput = upload.querySelector('input[name="ape_year"]');
    const isClinic = upload.dataset.isClinic === "1";
    const batchEndpoint = upload.dataset.batchEndpoint || window.location.href;
    const csrfToken = upload.dataset.csrf || (upload.querySelector('input[name="csrf_token"]')?.value ?? "");
    const resultsBase = upload.dataset.resultsBase || "?page=diagnostics&view=results";
    const defaultSubmitText = submit ? submit.textContent : "Upload & extract";

    const DOC_TYPE_LABELS = {
        laboratory: "Laboratory",
        ecg: "ECG",
        xray: "X-Ray",
        other: "Other",
    };

    let stream;
    let lastDeviceId = "";
    let submitting = false;
    let captureCounter = 0;
    let itemSeq = 0;
    let pendingShot = null;
    const queue = [];

    function activeDocType() {
        const checked = upload.querySelector('input[name="document_type"]:checked');
        if (checked) return checked.value;
        const sel = upload.querySelector('select[name="document_type"]');
        return sel ? sel.value : "laboratory";
    }

    function syncCameraStatusPill() {
        if (!statusPill) return;
        const catLbl = DOC_TYPE_LABELS[activeDocType()] || "Report";
        const yr = apeYearInput && apeYearInput.value ? " · " + apeYearInput.value.trim() : "";
        const pendingN = queue.filter(i => i.state === "queued" || i.state === "error").length;
        statusPill.textContent = pendingN > 0
            ? `${catLbl} · ${pendingN} ${pendingN === 1 ? "page" : "pages"} queued`
            : `${catLbl}${yr}`;
    }

    function syncCameraControls() {
        const queuedItems = queue.filter(i => i.state === "queued" || i.state === "error");
        const count = queuedItems.length;
        const lastWithThumb = [...queuedItems].reverse().find(i => i.thumbUrl);
        if (camThumbWrap) camThumbWrap.hidden = count === 0;
        if (camAltNative) camAltNative.hidden = count > 0;
        if (camThumbBadge) camThumbBadge.textContent = String(count);
        if (camThumbImg) {
            if (lastWithThumb && lastWithThumb.thumbUrl) {
                camThumbImg.src = lastWithThumb.thumbUrl;
            } else {
                camThumbImg.removeAttribute("src");
            }
        }
        if (camDoneUpload) {
            camDoneUpload.hidden = count === 0;
            camDoneUpload.textContent = count > 0 ? `Upload (${count})` : "Upload";
        }
        if (camAltFiles) camAltFiles.hidden = count > 0;
        syncCameraStatusPill();
    }

    function syncTypeCards() {
        const current = activeDocType();
        typeCards.forEach(card => {
            const radio = card.querySelector('input[type="radio"]');
            card.classList.toggle("is-selected", Boolean(radio && radio.value === current));
        });
        syncCameraStatusPill();
    }

    typeCards.forEach(card => {
        const radio = card.querySelector('input[type="radio"]');
        if (radio) {
            radio.addEventListener("change", () => {
                syncTypeCards();
                const nextType = activeDocType();
                queue.forEach(item => {
                    if (item.state === "queued") {
                        item.docType = nextType;
                    }
                });
                renderQueue();
            });
        }
    });
    if (apeYearInput) apeYearInput.addEventListener("input", syncCameraStatusPill);
    syncTypeCards();
    updateSubmitLabel();

    function formatSize(bytes) {
        if (bytes >= 1024 * 1024) {
            return (bytes / (1024 * 1024)).toFixed(2) + " MB";
        }
        return Math.max(1, Math.round(bytes / 1024)) + " KB";
    }

    function showMessage(message, kind = "") {
        if (!status) return;
        status.textContent = message;
        status.className = kind ? "notice " + kind : "notice";
        status.hidden = !message;
    }

    function clearPendingShot() {
        if (pendingShot && pendingShot.url) {
            URL.revokeObjectURL(pendingShot.url);
        }
        pendingShot = null;
        if (shotImg) shotImg.removeAttribute("src");
    }

    function showCameraStage(mode) {
        if (liveStage) liveStage.hidden = mode !== "live";
        if (reviewStage) reviewStage.hidden = mode !== "review";
    }

    function setCameraError(title, copy) {
        if (!camErrorBox) return;
        if (!title) {
            camErrorBox.hidden = true;
            return;
        }
        if (camErrorTitle) camErrorTitle.textContent = title;
        if (camErrorCopy) camErrorCopy.textContent = copy || "";
        camErrorBox.hidden = false;
    }

    // Release all active camera media tracks to turn off the device camera indicator.
    function stopTracksOnly() {
        if (stream) {
            stream.getTracks().forEach(track => {
                track.onended = null;
                track.stop();
            });
            stream = undefined;
        }
        if (view) view.srcObject = null;
        if (captureBtn) captureBtn.disabled = true;
    }

    // Release the camera when the user closes the preview and revoke any temporary shot URL.
    function stopCamera() {
        stopTracksOnly();
        clearPendingShot();
        setCameraError("");
        showCameraStage("live");
        if (panel) panel.hidden = true;
        document.body.classList.remove("cam-open");
    }

    function shortCameraLabel(rawLabel, idx) {
        const cleaned = (rawLabel || "")
            .replace(/\s*\([^)]*\)/g, "")
            .replace(/\bcamera\b/gi, "")
            .replace(/\s+/g, " ")
            .trim();
        if (!cleaned) return "Camera " + (idx + 1);
        return cleaned.length > 18 ? cleaned.slice(0, 17) + "…" : cleaned;
    }

    async function refreshCameraList(activeDeviceId) {
        if (!navigator.mediaDevices?.enumerateDevices || !list) return;
        const devices = (await navigator.mediaDevices.enumerateDevices()).filter(d => d.kind === "videoinput");
        list.replaceChildren(...devices.map((d, i) => new Option(shortCameraLabel(d.label, i), d.deviceId)));
        if (activeDeviceId && devices.some(d => d.deviceId === activeDeviceId)) {
            list.value = activeDeviceId;
        } else if (list.options[0]) {
            list.value = list.options[0].value;
        }
        if (list.value) lastDeviceId = list.value;
        const wrap = list.closest(".cam-lens-wrap");
        if (wrap) wrap.hidden = devices.length <= 1;
    }

    async function startCamera(deviceId) {
        if (submitting || !view || !panel) return;
        panel.hidden = false;
        document.body.classList.add("cam-open");
        showCameraStage("live");
        syncCameraControls();
        setCameraError("");

        if (!navigator.mediaDevices?.getUserMedia) {
            setCameraError("Live camera unavailable here", "Open your phone’s built-in camera below or choose scanned files instead.");
            return;
        }
        if (open) open.disabled = true;
        stopTracksOnly();
        try {
            const preferredId = deviceId || lastDeviceId;
            const constraints = preferredId
                ? { deviceId: { exact: preferredId }, width: { ideal: 1920 }, height: { ideal: 1080 } }
                : { facingMode: { ideal: "environment" }, width: { ideal: 1920 }, height: { ideal: 1080 } };
            try {
                stream = await navigator.mediaDevices.getUserMedia({ video: constraints, audio: false });
            } catch (firstError) {
                if (preferredId) {
                    stream = await navigator.mediaDevices.getUserMedia({
                        video: { facingMode: { ideal: "environment" }, width: { ideal: 1920 }, height: { ideal: 1080 } },
                        audio: false,
                    });
                } else {
                    throw firstError;
                }
            }
            const track = stream.getVideoTracks()[0];
            if (track) {
                track.onended = () => {
                    stopTracksOnly();
                    setCameraError("Camera disconnected", "Tap below to use your phone’s built-in camera or pick files.");
                };
            }
            view.srcObject = stream;
            await view.play().catch(() => {});
            await refreshCameraList(track ? track.getSettings().deviceId : "");
            if (captureBtn) captureBtn.disabled = !(view.videoWidth > 0);
            showMessage("");
        } catch {
            stopTracksOnly();
            setCameraError("Camera permission needed", "Allow camera access in your browser, or use your phone’s built-in camera below.");
        } finally {
            if (open) open.disabled = false;
        }
    }

    function validateSelectedFile(selected) {
        if (!selected) return "Choose a PDF, JPG, or PNG file, or scan a page with your camera.";
        if (selected.size < 1) return "The selected file is empty.";
        if (selected.size > MAX_UPLOAD_BYTES) {
            return "Exceeds the 8 MB per-file limit (" + formatSize(selected.size) + "). Scan at a lower resolution.";
        }
        const mimeOk = selected.type ? ALLOWED_MIME.has(selected.type) : false;
        const extOk = ALLOWED_EXT.test(selected.name || "");
        if (!mimeOk && !extOk) return "Unsupported file type. Upload a PDF, JPG, or PNG scan.";
        return "";
    }

    function isImageFile(f) {
        return f && (f.type === "image/jpeg" || f.type === "image/png" || /\.(?:jpe?g|png)$/i.test(f.name || ""));
    }

    function updateSubmitLabel() {
        if (!submit) return;
        const pendingCount = queue.filter(i => i.state === "queued" || i.state === "error").length;
        if (!submitting) {
            if (pendingCount > 0) {
                submit.textContent = (isClinic ? "Scan & extract " : "Upload & extract ")
                    + pendingCount + (pendingCount === 1 ? " file" : " files");
            } else {
                submit.textContent = defaultSubmitText;
            }
        }
        if (clearQueueBtn) clearQueueBtn.hidden = queue.length === 0;
        if (submitRow) submitRow.hidden = pendingCount === 0 && !submitting;
        if (fileSummary) {
            if (queue.length > 0) {
                const totalBytes = queue.reduce((acc, i) => acc + i.size, 0);
                fileSummary.textContent = queue.length + (queue.length === 1 ? " file queued" : " files queued") + " · " + formatSize(totalBytes) + " total";
                fileSummary.hidden = false;
            } else {
                fileSummary.textContent = "";
                fileSummary.hidden = true;
            }
        }
        syncCameraControls();
    }

    function renderQueue() {
        if (!queueWrap || !queueList) {
            updateSubmitLabel();
            return;
        }
        queueWrap.hidden = queue.length === 0;
        if (queueCount) {
            const done = queue.filter(i => i.state === "extracted" || i.state === "saved" || i.state === "duplicate").length;
            queueCount.textContent = done > 0
                ? `${queue.length} ${queue.length === 1 ? "file" : "files"} · ${done} processed`
                : `${queue.length} ${queue.length === 1 ? "file" : "files"} queued`;
        }
        const frag = document.createDocumentFragment();
        queue.forEach(item => {
            const li = document.createElement("li");
            li.className = "batch-queue-item is-" + item.state;

            const thumb = document.createElement("span");
            thumb.className = "batch-q-thumb";
            if (item.thumbUrl) {
                const img = document.createElement("img");
                img.src = item.thumbUrl;
                img.alt = "";
                thumb.appendChild(img);
            } else {
                thumb.textContent = "PDF";
            }

            const info = document.createElement("div");
            info.className = "batch-q-info";
            const title = document.createElement("strong");
            title.textContent = item.name;
            const meta = document.createElement("small");
            meta.textContent = formatSize(item.size) + (item.message ? " · " + item.message : "");
            info.append(title, meta);

            const controls = document.createElement("div");
            controls.className = "batch-q-actions";

            if (item.state === "queued" || item.state === "error") {
                const sel = document.createElement("select");
                sel.className = "batch-q-type";
                sel.setAttribute("aria-label", "Category for " + item.name);
                sel.disabled = submitting;
                Object.entries(DOC_TYPE_LABELS).forEach(([k, lbl]) => {
                    sel.add(new Option(lbl, k, false, item.docType === k));
                });
                sel.addEventListener("change", () => { item.docType = sel.value; });
                controls.appendChild(sel);
            } else {
                const pill = document.createElement("span");
                pill.className = "batch-q-pill is-" + item.state;
                pill.textContent = item.state === "scanning"
                    ? "Scanning…"
                    : item.state === "extracted"
                        ? (item.readingCount + " tests")
                        : item.state === "duplicate"
                            ? "Already uploaded"
                            : "Saved";
                controls.appendChild(pill);
            }

            if (item.reviewUrl && (item.state === "extracted" || item.state === "saved" || item.state === "duplicate")) {
                const link = document.createElement("a");
                link.className = "batch-q-link";
                link.href = item.reviewUrl;
                link.textContent = item.draft ? "Review draft" : (isClinic ? "Review" : "Open");
                controls.appendChild(link);
            }

            if (!submitting && (item.state === "queued" || item.state === "error")) {
                const rm = document.createElement("button");
                rm.type = "button";
                rm.className = "batch-q-remove";
                rm.setAttribute("aria-label", "Remove " + item.name);
                rm.textContent = "×";
                rm.addEventListener("click", () => {
                    const idx = queue.findIndex(q => q.id === item.id);
                    if (idx !== -1) {
                        if (queue[idx].thumbUrl) URL.revokeObjectURL(queue[idx].thumbUrl);
                        queue.splice(idx, 1);
                        renderQueue();
                    }
                });
                controls.appendChild(rm);
            }

            li.append(thumb, info, controls);
            frag.appendChild(li);
        });
        queueList.replaceChildren(frag);
        updateSubmitLabel();
    }

    function canvasToJpegBlob(canvas, quality) {
        return new Promise(resolve => canvas.toBlob(resolve, "image/jpeg", quality));
    }

    async function normalizeNativeImageFile(f) {
        // Compress oversized >2.5 MB phone camera images cleanly on-canvas so mobile uploads stay fast & crisp.
        if (!f || !f.type.startsWith("image/") || f.size <= 2.5 * 1024 * 1024) {
            const buf = await f.arrayBuffer();
            const bytes = new Uint8Array(buf);
            return {
                bytes,
                mime: f.type || "image/jpeg",
                name: f.name || ("camera-scan-" + (++captureCounter) + ".jpg"),
                size: bytes.byteLength,
                file: f,
            };
        }
        try {
            const url = URL.createObjectURL(f);
            const img = await new Promise((resolve, reject) => {
                const el = new Image();
                el.onload = () => resolve(el);
                el.onerror = reject;
                el.src = url;
            });
            URL.revokeObjectURL(url);
            const maxDim = 2048;
            const scale = Math.min(1, maxDim / Math.max(img.naturalWidth || 1, img.naturalHeight || 1));
            const canvas = document.createElement("canvas");
            canvas.width = Math.max(1, Math.round((img.naturalWidth || 1) * scale));
            canvas.height = Math.max(1, Math.round((img.naturalHeight || 1) * scale));
            canvas.getContext("2d").drawImage(img, 0, 0, canvas.width, canvas.height);
            let blob = await canvasToJpegBlob(canvas, 0.86);
            if (blob && blob.size > MAX_UPLOAD_BYTES) blob = await canvasToJpegBlob(canvas, 0.76);
            if (blob) {
                const bytes = new Uint8Array(await blob.arrayBuffer());
                const baseName = (f.name || "camera-scan").replace(/\.[^.]+$/, "") + ".jpg";
                return { bytes, mime: "image/jpeg", name: baseName, size: bytes.byteLength, file: null };
            }
        } catch {
            // Fall through to raw bytes if decoding fails
        }
        const buf = await f.arrayBuffer();
        const bytes = new Uint8Array(buf);
        return { bytes, mime: f.type || "image/jpeg", name: f.name || "camera-scan.jpg", size: bytes.byteLength, file: f };
    }

    function pushMemoryItemToQueue(entry) {
        const memBlob = new Blob([entry.bytes], { type: entry.mime });
        const thumbUrl = entry.mime.startsWith("image/") ? URL.createObjectURL(memBlob) : "";
        queue.push({
            id: ++itemSeq,
            file: entry.file || null,
            bytes: entry.bytes,
            mime: entry.mime,
            name: entry.name,
            size: entry.size,
            docType: activeDocType(),
            state: "queued",
            message: "Ready to upload",
            thumbUrl,
            reviewUrl: "",
            reportUrl: "",
            readingCount: 0,
            panels: [],
        });
        if (summaryBox) summaryBox.hidden = true;
        renderQueue();
    }

    async function addFilesToQueue(fileList, fromNativeCamera = false) {
        const chosen = Array.from(fileList || []);
        if (!chosen.length) return;
        const rejected = [];
        for (const f of chosen) {
            if (fromNativeCamera) {
                try {
                    const norm = await normalizeNativeImageFile(f);
                    if (norm.size < 1 || norm.size > MAX_UPLOAD_BYTES) {
                        rejected.push(norm.name + ": Exceeds 8 MB upload limit.");
                        continue;
                    }
                    pushMemoryItemToQueue(norm);
                } catch {
                    rejected.push((f.name || "Photo") + ": Could not read captured photo.");
                }
                continue;
            }
            const err = validateSelectedFile(f);
            if (err) {
                rejected.push(f.name + ": " + err);
                continue;
            }
            let bytes = null;
            try {
                bytes = new Uint8Array(await f.arrayBuffer());
            } catch {
                bytes = null;
            }
            const mime = f.type || (/\.pdf$/i.test(f.name) ? "application/pdf" : (/\.png$/i.test(f.name) ? "image/png" : "image/jpeg"));
            const thumbUrl = isImageFile(f)
                ? URL.createObjectURL(bytes ? new Blob([bytes], { type: mime }) : f)
                : "";
            queue.push({
                id: ++itemSeq,
                file: f,
                bytes,
                mime,
                name: f.name,
                size: bytes ? bytes.byteLength : f.size,
                docType: activeDocType(),
                state: "queued",
                message: "Ready to upload",
                thumbUrl,
                reviewUrl: "",
                reportUrl: "",
                readingCount: 0,
                panels: [],
            });
        }
        if (rejected.length) {
            showMessage(rejected.slice(0, 2).join(" "), "error");
        } else {
            showMessage("");
        }
        if (summaryBox) summaryBox.hidden = true;
        renderQueue();
    }

    if (view) {
        view.addEventListener("loadedmetadata", () => {
            if (captureBtn && view.videoWidth > 0) captureBtn.disabled = false;
        });
    }

    if (uploadTrigger && file) {
        uploadTrigger.addEventListener("click", () => {
            if (!submitting) file.click();
        });
    }

    camFilesBtns.forEach(btn => {
        btn.addEventListener("click", () => {
            if (submitting || !file) return;
            stopCamera();
            file.click();
        });
    });

    nativeCamBtns.forEach(btn => {
        btn.addEventListener("click", () => {
            if (submitting || !nativeCamInput) return;
            stopCamera();
            nativeCamInput.click();
        });
    });

    if (nativeCamInput) {
        nativeCamInput.addEventListener("change", async () => {
            if (nativeCamInput.files && nativeCamInput.files.length > 0) {
                await addFilesToQueue(nativeCamInput.files, true);
                nativeCamInput.value = "";
                if (queueWrap) queueWrap.scrollIntoView({ behavior: "smooth", block: "nearest" });
            }
        });
    }

    if (file) {
        file.addEventListener("change", async () => {
            stopCamera();
            if (file.files && file.files.length > 0) {
                await addFilesToQueue(file.files, false);
                file.value = "";
            }
        });
    }

    if (dropzone) {
        ["dragenter", "dragover"].forEach(evt => {
            dropzone.addEventListener(evt, e => {
                e.preventDefault();
                if (!submitting) dropzone.classList.add("is-dragover");
            });
        });
        ["dragleave", "dragend"].forEach(evt => {
            dropzone.addEventListener(evt, () => dropzone.classList.remove("is-dragover"));
        });
        dropzone.addEventListener("drop", async e => {
            e.preventDefault();
            dropzone.classList.remove("is-dragover");
            if (submitting) return;
            if (e.dataTransfer?.files?.length) {
                await addFilesToQueue(e.dataTransfer.files, false);
            }
        });
    }

    if (clearQueueBtn) {
        clearQueueBtn.addEventListener("click", () => {
            if (submitting) return;
            queue.forEach(item => { if (item.thumbUrl) URL.revokeObjectURL(item.thumbUrl); });
            queue.length = 0;
            if (progressBox) progressBox.hidden = true;
            if (summaryBox) summaryBox.hidden = true;
            showMessage("");
            renderQueue();
        });
    }

    if (open) open.addEventListener("click", () => startCamera(lastDeviceId));
    if (list) {
        list.addEventListener("change", () => {
            lastDeviceId = list.value;
            startCamera(list.value);
        });
    }
    if (navigator.mediaDevices?.addEventListener) {
        navigator.mediaDevices.addEventListener("devicechange", () => {
            if (stream) refreshCameraList(lastDeviceId);
        });
    }
    closeBtns.forEach(btn => {
        btn.addEventListener("click", () => {
            stopCamera();
            showMessage("");
        });
    });
    if (camThumbWrap) {
        camThumbWrap.addEventListener("click", () => {
            stopCamera();
            if (queueWrap) queueWrap.scrollIntoView({ behavior: "smooth", block: "nearest" });
        });
    }
    if (camDoneUpload) {
        camDoneUpload.addEventListener("click", () => {
            stopCamera();
            runBatchUpload();
        });
    }
    document.addEventListener("keydown", e => {
        if (e.key === "Escape" && panel && !panel.hidden) {
            stopCamera();
        }
    });

    if (captureBtn && view) {
        captureBtn.addEventListener("click", async () => {
            if (!view.videoWidth || !view.videoHeight) return;
            captureBtn.disabled = true;
            if (flashLayer) {
                flashLayer.classList.remove("is-flashing");
                void flashLayer.offsetWidth;
                flashLayer.classList.add("is-flashing");
            }
            const maxDim = 2048;
            const scale = Math.min(1, maxDim / Math.max(view.videoWidth, view.videoHeight));
            const canvas = document.createElement("canvas");
            canvas.width = Math.max(1, Math.round(view.videoWidth * scale));
            canvas.height = Math.max(1, Math.round(view.videoHeight * scale));
            canvas.getContext("2d").drawImage(view, 0, 0, canvas.width, canvas.height);

            let blob = await canvasToJpegBlob(canvas, 0.88);
            if (blob && blob.size > 4 * 1024 * 1024) blob = await canvasToJpegBlob(canvas, 0.78);
            if (!blob || blob.size > MAX_UPLOAD_BYTES) {
                captureBtn.disabled = false;
                setCameraError("Could not capture image", "Try capturing again or use your phone’s built-in camera.");
                return;
            }
            // Immediately materialize into an immutable Uint8Array so iOS WKWebView never drops the blob on upload.
            const bytes = new Uint8Array(await blob.arrayBuffer());
            const memBlob = new Blob([bytes], { type: "image/jpeg" });
            clearPendingShot();
            captureCounter += 1;
            pendingShot = {
                bytes,
                mime: "image/jpeg",
                name: "camera-scan-" + captureCounter + ".jpg",
                size: bytes.byteLength,
                url: URL.createObjectURL(memBlob),
            };
            if (shotImg) shotImg.src = pendingShot.url;
            if (shotMeta) shotMeta.textContent = `${canvas.width}×${canvas.height} · ${formatSize(bytes.byteLength)}`;
            showCameraStage("review");
            captureBtn.disabled = false;
        });
    }

    shotRetakeBtns.forEach(btn => {
        btn.addEventListener("click", () => {
            clearPendingShot();
            showCameraStage("live");
            if (view && stream) view.play().catch(() => {});
        });
    });

    if (shotAddMoreBtn) {
        shotAddMoreBtn.addEventListener("click", () => {
            if (!pendingShot) return;
            pushMemoryItemToQueue(pendingShot);
            clearPendingShot();
            showCameraStage("live");
            if (view && stream) view.play().catch(() => {});
        });
    }

    if (shotUploadBtn) {
        shotUploadBtn.addEventListener("click", () => {
            if (pendingShot) {
                pushMemoryItemToQueue(pendingShot);
                clearPendingShot();
            }
            stopCamera();
            runBatchUpload();
        });
    }

    function bytesToBase64(uint8) {
        let binary = "";
        const step = 0x8000;
        for (let i = 0; i < uint8.length; i += step) {
            binary += String.fromCharCode.apply(null, uint8.subarray(i, i + step));
        }
        return btoa(binary);
    }

    function xhrPost(url, body, contentType, onUploadFraction) {
        return new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();
            xhr.open("POST", url, true);
            xhr.withCredentials = true;
            xhr.timeout = 120000;
            xhr.setRequestHeader("X-Requested-With", "fetch");
            if (contentType) xhr.setRequestHeader("Content-Type", contentType);
            if (xhr.upload && typeof onUploadFraction === "function") {
                xhr.upload.onprogress = evt => {
                    if (evt.lengthComputable && evt.total > 0) {
                        onUploadFraction(Math.min(1, evt.loaded / evt.total));
                    }
                };
            }
            xhr.onload = () => {
                let data = null;
                try {
                    data = JSON.parse(xhr.responseText);
                } catch {
                    data = null;
                }
                resolve({ status: xhr.status, ok: xhr.status >= 200 && xhr.status < 300, data });
            };
            xhr.onerror = () => reject(new Error("network"));
            xhr.ontimeout = () => reject(new Error("timeout"));
            xhr.send(body);
        });
    }

    async function uploadSingleItem(item, apeYearVal, empIdVal, onFraction) {
        // 1. Primary path: memory-backed Blob via XMLHttpRequest multipart/form-data.
        const blobToSend = item.bytes
            ? new Blob([item.bytes], { type: item.mime })
            : item.file;
        const fd = new FormData();
        fd.append("csrf_token", csrfToken);
        fd.append("action", "upload_batch_item");
        fd.append("document_type", item.docType);
        fd.append("ape_year", apeYearVal);
        if (empIdVal) fd.append("employee_id", empIdVal);
        fd.append("report_file", blobToSend, item.name);

        let res = null;
        let transportFailed = false;
        try {
            res = await xhrPost(batchEndpoint, fd, null, onFraction);
        } catch {
            transportFailed = true;
        }

        const msgText = (res && res.data && res.data.message) ? String(res.data.message) : "";
        const shouldFallbackB64 = transportFailed
            || (res && !res.ok && (
                res.status === 400
                || res.status === 502
                || /upload could not be completed|interrupted mid-transfer|empty/i.test(msgText)
            ));

        // 2. Automatic resilient fallback for iOS WKWebView / tunnel multipart quirks: standard URL-encoded base64 POST.
        if (shouldFallbackB64) {
            let rawBytes = item.bytes;
            if (!rawBytes && item.file) {
                try {
                    rawBytes = new Uint8Array(await item.file.arrayBuffer());
                    item.bytes = rawBytes;
                } catch {
                    rawBytes = null;
                }
            }
            if (rawBytes && rawBytes.byteLength > 0 && rawBytes.byteLength <= MAX_UPLOAD_BYTES) {
                const params = new URLSearchParams();
                params.set("csrf_token", csrfToken);
                params.set("action", "upload_batch_item");
                params.set("document_type", item.docType);
                params.set("ape_year", apeYearVal);
                if (empIdVal) params.set("employee_id", empIdVal);
                params.set("file_name", item.name);
                params.set("file_b64", bytesToBase64(rawBytes));
                try {
                    res = await xhrPost(
                        batchEndpoint,
                        params.toString(),
                        "application/x-www-form-urlencoded; charset=UTF-8",
                        onFraction
                    );
                    transportFailed = false;
                } catch {
                    transportFailed = true;
                }
            }
        }
        return { res, transportFailed };
    }

    function renderBatchSummary(stats, firstReviewUrl, mainCat) {
        if (!summaryBox) return;
        const drafts = queue.filter(item => item.draft);
        const panelsList = Array.from(stats.panels);
        const anySucceeded = stats.uploaded > 0 || stats.duplicates > 0;
        const heading = stats.failed === 0
            ? (stats.uploaded === 1 ? "Scan uploaded" : "All scans uploaded")
            : (anySucceeded ? "Uploaded with some issues" : "Upload couldn’t finish");
        const parts = [];
        if (stats.uploaded > 0) parts.push(stats.uploaded + (stats.uploaded === 1 ? " scan saved" : " scans saved"));
        if (stats.readings > 0) parts.push(stats.readings + " lab values extracted");
        if (panelsList.length > 0) parts.push(panelsList.join(", "));
        if (stats.duplicates > 0) parts.push(stats.duplicates + " already on file");
        if (stats.failed > 0) parts.push(stats.failed + " failed");

        summaryBox.replaceChildren();
        const strong = document.createElement("strong");
        strong.textContent = drafts.length && !stats.failed ? "Lab drafts ready to check" : heading;
        const p = document.createElement("p");
        p.textContent = parts.join(" · ") + (drafts.length ? ". Open each lab draft and submit it to the clinic." : "");
        const actions = document.createElement("div");
        actions.className = "actions";

        if (anySucceeded) {
            if (firstReviewUrl) {
                const revBtn = document.createElement("a");
                revBtn.className = "button primary";
                revBtn.href = drafts[0]?.reportUrl || firstReviewUrl;
                revBtn.textContent = drafts.length ? "Review & submit" : (isClinic ? "Review report" : "Open report");
                actions.appendChild(revBtn);
            }
            const viewUrl = resultsBase + "&cat=" + encodeURIComponent(mainCat === "other" ? "laboratory" : mainCat);
            const viewBtn = document.createElement("a");
            viewBtn.className = firstReviewUrl ? "button secondary" : "button primary";
            viewBtn.href = viewUrl;
            viewBtn.textContent = "View results";
            actions.appendChild(viewBtn);
        }

        if (stats.failed > 0) {
            const retryBtn = document.createElement("button");
            retryBtn.type = "button";
            retryBtn.className = anySucceeded ? "button secondary" : "button primary";
            retryBtn.textContent = "Retry failed";
            retryBtn.addEventListener("click", () => runBatchUpload());
            actions.appendChild(retryBtn);

            if (!anySucceeded) {
                const scanAgain = document.createElement("button");
                scanAgain.type = "button";
                scanAgain.className = "button secondary";
                scanAgain.textContent = "Scan again";
                scanAgain.addEventListener("click", () => startCamera(lastDeviceId));
                actions.appendChild(scanAgain);
            }
        }

        summaryBox.className = "batch-summary-box" + (stats.failed > 0 ? " has-errors" : "");
        summaryBox.append(strong, p, actions);
        summaryBox.hidden = false;
    }

    async function runBatchUpload() {
        if (submitting) return;
        const empSelect = upload.querySelector('select[name="employee_id"]');
        if (empSelect && !empSelect.value) {
            showMessage("Select an employee before uploading scanned reports.", "error");
            empSelect.focus();
            return;
        }
        const pending = queue.filter(i => i.state === "queued" || i.state === "error");
        if (pending.length === 0) {
            showMessage("Scan a page with your camera or choose a PDF, JPG, or PNG file first.", "error");
            return;
        }

        submitting = true;
        stopCamera();
        if (submit) {
            submit.disabled = true;
            submit.textContent = "Uploading & scanning…";
        }
        if (open) open.disabled = true;
        if (uploadTrigger) uploadTrigger.disabled = true;
        if (clearQueueBtn) clearQueueBtn.disabled = true;
        if (summaryBox) summaryBox.hidden = true;
        showMessage("");

        if (progressBox) {
            progressBox.hidden = false;
            progressBox.classList.remove("is-done", "is-error");
            progressBox.classList.add("is-running");
            progressBox.scrollIntoView({ behavior: "smooth", block: "nearest" });
        }
        const apeYearVal = apeYearInput ? apeYearInput.value : "";
        const empIdVal = empSelect ? empSelect.value : "";

        const stats = { uploaded: 0, duplicates: 0, failed: 0, readings: 0, panels: new Set(), previewChips: [] };
        let firstReviewUrl = "";
        const total = pending.length;

        const firstItem = pending[0];
        const catTitleMap = {
            laboratory: "Scanning lab report…",
            ecg: "Reading ECG tracing…",
            xray: "Processing X-Ray scan…",
            other: "Scanning clinical file…",
        };
        portalScanStage.start({
            mode: "intake",
            pill: total > 1 ? `Batch · 1 of ${total}` : "RapidOCR Scan",
            title: catTitleMap[firstItem?.docType] || "Scanning your report…",
            thumbUrl: firstItem?.thumbUrl || "",
            file: firstItem?.file || null,
        });

        for (let i = 0; i < total; i++) {
            const item = pending[i];
            item.state = "scanning";
            item.message = "Uploading & running OCR…";
            renderQueue();
            if (i > 0) {
                portalScanStage.setPage(i, total, item.name, item.thumbUrl || "", item.file || null);
            }

            const updatePct = frac => {
                const pct = Math.min(99, Math.round(((i + frac * 0.85) / total) * 100));
                if (progressPct) progressPct.textContent = pct + "%";
                if (progressBar) progressBar.value = pct;
                portalScanStage.setUploadFraction(frac, i, total);
            };
            if (progressLabel) progressLabel.textContent = total === 1
                ? `Uploading ${item.name}…`
                : `Uploading ${i + 1} of ${total}: ${item.name}`;
            updatePct(0.1);

            const { res, transportFailed } = await uploadSingleItem(item, apeYearVal, empIdVal, frac => updatePct(frac));
            if (!transportFailed && res && res.ok && res.data && res.data.ok) {
                const data = res.data;
                item.state = data.status === "duplicate" ? "duplicate" : (data.reading_count > 0 ? "extracted" : "saved");
                item.message = data.message || "Uploaded";
                item.draft = !!data.draft;
                item.reviewUrl = isClinic ? data.review_url : data.report_url;
                item.reportUrl = data.report_url || "";
                item.readingCount = Number(data.reading_count || 0);
                item.panels = Array.isArray(data.panels) ? data.panels : [];
                if (Array.isArray(data.extracted_preview)) {
                    data.extracted_preview.forEach(tok => {
                        if (stats.previewChips.length < 5 && !stats.previewChips.includes(tok)) {
                            stats.previewChips.push(tok);
                        }
                    });
                }
                if (!firstReviewUrl && item.reviewUrl) firstReviewUrl = item.reviewUrl;
                if (data.status === "duplicate") {
                    stats.duplicates += 1;
                } else {
                    stats.uploaded += 1;
                    stats.readings += item.readingCount;
                    item.panels.forEach(p => stats.panels.add(p));
                }
            } else {
                item.state = "error";
                item.message = (res && res.data && res.data.message)
                    ? res.data.message
                    : (transportFailed ? "Connection interrupted. Tap retry to upload again." : ("Upload failed (HTTP " + (res ? res.status : "error") + ")"));
                stats.failed += 1;
            }
            const pctAfter = Math.round(((i + 1) / total) * 100);
            if (progressPct) progressPct.textContent = pctAfter + "%";
            if (progressBar) progressBar.value = pctAfter;
            renderQueue();
        }

        if (progressBox) {
            progressBox.classList.remove("is-running");
            progressBox.classList.add(stats.failed > 0 && stats.uploaded === 0 && stats.duplicates === 0 ? "is-error" : "is-done");
        }
        if (progressLabel) {
            progressLabel.textContent = stats.failed === 0
                ? (total === 1 ? "Completed" : `Completed ${total} of ${total} files`)
                : (stats.uploaded + stats.duplicates > 0 ? `${stats.uploaded + stats.duplicates} uploaded · ${stats.failed} failed` : "Upload failed");
        }

        submitting = false;
        if (submit) submit.disabled = false;
        if (open) open.disabled = false;
        if (uploadTrigger) uploadTrigger.disabled = false;
        if (clearQueueBtn) clearQueueBtn.disabled = false;
        renderQueue();
        renderBatchSummary(stats, firstReviewUrl, activeDocType());

        const anyOk = stats.uploaded > 0 || stats.duplicates > 0;
        const fallbackChips = stats.previewChips.length
            ? stats.previewChips
            : Array.from(stats.panels).slice(0, 4);

        // Single-file scan: mascot victory jump + real extracted word chips, then open results right away!
        if (total === 1 && stats.failed === 0 && firstReviewUrl) {
            const celTitle = stats.duplicates > 0
                ? "Already on file!"
                : (stats.readings > 0
                    ? `Extracted ${stats.readings} ${stats.readings === 1 ? "value" : "values"}!`
                    : "Scan ready to open!");
            const celSub = isClinic
                ? "Opening editable review fields…"
                : (queue.some(item => item.draft) ? "Check your draft before submitting…" : "Opening your report…");
            if (progressLabel) progressLabel.textContent = celSub;
            portalScanStage.celebrate({
                pill: stats.readings > 0 ? "OCR Extracted" : "Saved",
                title: celTitle,
                sub: celSub,
                chips: fallbackChips,
                redirectUrl: firstReviewUrl,
                ctaLabel: isClinic ? "Review report now →" : "Open report now →",
                delayMs: 1150,
            });
        } else if (anyOk) {
            portalScanStage.celebrate({
                pill: "Batch complete",
                title: stats.readings > 0
                    ? `${stats.uploaded} saved · ${stats.readings} values extracted!`
                    : `${stats.uploaded + stats.duplicates} ${stats.uploaded + stats.duplicates === 1 ? "scan" : "scans"} ready!`,
                sub: "Showing your upload summary below…",
                chips: fallbackChips,
                autoCloseMs: 1200,
            });
        } else {
            portalScanStage.close();
        }
    }

    upload.addEventListener("submit", event => {
        event.preventDefault();
        runBatchUpload();
    });

    window.addEventListener("pageshow", () => {
        submitting = false;
        if (submit) {
            submit.disabled = false;
            updateSubmitLabel();
        }
        if (open) open.disabled = false;
        if (uploadTrigger) uploadTrigger.disabled = false;
        if (clearQueueBtn) clearQueueBtn.disabled = false;
    });

    // Always release hardware camera tracks and revoke blob preview URLs when leaving the page.
    window.addEventListener("pagehide", () => {
        stopCamera();
        queue.forEach(item => { if (item.thumbUrl) URL.revokeObjectURL(item.thumbUrl); });
    });
    window.addEventListener("beforeunload", stopCamera);
}

const printButton = document.querySelector("[data-print]");
if (printButton) printButton.addEventListener("click", () => window.print());

// --- 4. Hero landing modal controls (Sign in / Create Account frosted-glass sheets) ---
const heroModals = document.querySelectorAll("[data-hero-modal]");
if (heroModals.length) {
    let lastTrigger = null;

    function syncHeroBackdrop() {
        const anyOpen = Array.from(heroModals).some(modal => !modal.hidden);
        document.body.classList.toggle("hero-sheet-open", anyOpen);
    }

    function openHeroModal(name, trigger = null) {
        if (trigger) {
            lastTrigger = trigger;
        }
        let opened = null;
        heroModals.forEach(modal => {
            const match = modal.getAttribute("data-hero-modal") === name;
            modal.hidden = !match;
            if (match) {
                opened = modal;
            }
        });
        syncHeroBackdrop();
        if (opened) {
            const focusTarget = opened.querySelector("input:not([type=hidden]), button.demo-account, button.hero-pill, button.hero-modal-close");
            if (focusTarget instanceof HTMLElement) {
                focusTarget.focus();
            }
        }
    }

    function closeHeroModals() {
        heroModals.forEach(modal => { modal.hidden = true; });
        syncHeroBackdrop();
        if (window.location.hash === "#signin" || window.location.hash === "#create-account") {
            history.replaceState(null, "", window.location.pathname + window.location.search);
        }
        if (lastTrigger instanceof HTMLElement) {
            lastTrigger.focus();
            lastTrigger = null;
        }
    }

    document.querySelectorAll("[data-hero-open]").forEach(trigger => {
        trigger.addEventListener("click", event => {
            event.preventDefault();
            const target = trigger.getAttribute("data-hero-open");
            if (target) {
                openHeroModal(target, trigger);
            }
        });
    });

    document.querySelectorAll("[data-hero-close]").forEach(closer => {
        closer.addEventListener("click", closeHeroModals);
    });

    document.addEventListener("keydown", event => {
        if (event.key === "Escape" && document.body.classList.contains("hero-sheet-open")) {
            closeHeroModals();
        }
    });

    // Honor direct #signin hash link, or server-opened flash dialog.
    if (window.location.hash === "#signin") {
        openHeroModal("signin");
    } else {
        syncHeroBackdrop();
    }
}

// --- 5. Create Account: role-driven Designated Office & searchable 21-office combobox ---
const registerForm = document.querySelector("[data-register-form]");
if (registerForm) {
    const STAFF_OFFICE_MAP = { ict: "ICT Unit", clinic: "Clinic" };
    const OFFICE_PLACEHOLDER = "Select your designated office";

    const roleSelect = registerForm.querySelector("[data-role-select]");
    const empWrap = registerForm.querySelector("[data-office-employee-wrap]");
    const staffWrap = registerForm.querySelector("[data-office-staff-wrap]");
    const officeValue = registerForm.querySelector("[data-office-value]");
    const officeReadonly = registerForm.querySelector("[data-office-readonly]");
    const officeTrigger = registerForm.querySelector("[data-office-trigger]");
    const officeTriggerText = registerForm.querySelector("[data-office-trigger-text]");
    const searchBtn = registerForm.querySelector("[data-office-search-btn]");
    const officeMenu = registerForm.querySelector("[data-office-menu]");
    const officeSearch = registerForm.querySelector("[data-office-search]");
    const officeOptions = Array.from(registerForm.querySelectorAll("[data-office-option]"));
    const officeEmpty = registerForm.querySelector("[data-office-empty]");
    const officeError = registerForm.querySelector("[data-office-error]");
    const lastNameInput = registerForm.querySelector('input[name="last_name"]');
    const firstNameInput = registerForm.querySelector('input[name="first_name"]');

    let previousRole = roleSelect ? roleSelect.value : "personnel";
    let activeIndex = -1;

    // Normalize dashes/spaces/case so both "admin - payroll" and "QAD" match reliably.
    function normalizeQuery(text) {
        return String(text || "").toLowerCase().replace(/[\u2013\u2014-]/g, " ").replace(/\s+/g, " ").trim();
    }

    function showOfficeError(message) {
        if (!officeError) return;
        officeError.textContent = message;
        officeError.hidden = !message;
    }

    function visibleOptions() {
        return officeOptions.filter(opt => !opt.hidden);
    }

    function setActiveOption(index) {
        const list = visibleOptions();
        officeOptions.forEach(opt => opt.classList.remove("is-active"));
        if (!list.length || index < 0 || index >= list.length) {
            activeIndex = -1;
            return;
        }
        activeIndex = index;
        list[index].classList.add("is-active");
        list[index].scrollIntoView({ block: "nearest" });
    }

    function filterOffices(rawQuery) {
        const needle = normalizeQuery(rawQuery);
        let matches = 0;
        officeOptions.forEach(opt => {
            const label = opt.getAttribute("data-office-option") || "";
            const matched = needle === "" || label.toLowerCase().includes(rawQuery.trim().toLowerCase()) || normalizeQuery(label).includes(needle);
            opt.hidden = !matched;
            if (matched) matches++;
        });
        if (officeEmpty) {
            officeEmpty.hidden = matches > 0;
        }
        setActiveOption(matches > 0 ? 0 : -1);
    }

    function openOfficeMenu(focusSearch = false) {
        if (!officeMenu || !officeTrigger || empWrap.hidden) return;
        officeMenu.hidden = false;
        officeTrigger.setAttribute("aria-expanded", "true");
        filterOffices(officeSearch ? officeSearch.value : "");
        if (focusSearch && officeSearch) {
            officeSearch.focus();
            officeSearch.select();
        }
    }

    function closeOfficeMenu() {
        if (!officeMenu || !officeTrigger) return;
        officeMenu.hidden = true;
        officeTrigger.setAttribute("aria-expanded", "false");
        setActiveOption(-1);
    }

    function setEmployeeOffice(name) {
        if (!officeValue || !officeTrigger || !officeTriggerText) return;
        officeValue.value = name;
        officeTriggerText.textContent = name || OFFICE_PLACEHOLDER;
        officeTrigger.classList.toggle("is-placeholder", !name);
        officeOptions.forEach(opt => {
            const selected = (opt.getAttribute("data-office-option") || "") === name;
            opt.classList.toggle("is-selected", selected);
            opt.setAttribute("aria-selected", selected ? "true" : "false");
        });
        if (name) {
            showOfficeError("");
        }
    }

    function syncRoleUI(fromRoleChange = false) {
        if (!roleSelect) return;
        const role = roleSelect.value;
        const staffOffice = STAFF_OFFICE_MAP[role];
        showOfficeError("");

        if (staffOffice) {
            // ICT staff -> "ICT Unit", Clinic staff -> "Clinic" (read-only; search button hidden).
            closeOfficeMenu();
            if (empWrap) empWrap.hidden = true;
            if (staffWrap) staffWrap.hidden = false;
            if (officeReadonly) officeReadonly.value = staffOffice;
            if (officeValue) officeValue.value = staffOffice;
        } else {
            // DepEd employee -> editable 21-office dropdown + "Search offices" button.
            if (staffWrap) staffWrap.hidden = true;
            if (empWrap) empWrap.hidden = false;
            if (fromRoleChange && previousRole !== "personnel") {
                // Switching back from ICT/Clinic staff resets to placeholder and reopens dropdown immediately.
                if (officeSearch) officeSearch.value = "";
                setEmployeeOffice("");
                openOfficeMenu(true);
            } else if (officeValue && !officeOptions.some(o => o.getAttribute("data-office-option") === officeValue.value)) {
                setEmployeeOffice("");
            }
        }
        previousRole = role;
    }

    if (roleSelect) {
        roleSelect.addEventListener("change", () => syncRoleUI(true));
    }

    if (officeTrigger) {
        officeTrigger.addEventListener("click", () => {
            if (officeMenu && !officeMenu.hidden) {
                closeOfficeMenu();
            } else {
                openOfficeMenu(false);
            }
        });
    }

    // "Search offices" button opens the dropdown and immediately focuses the search input.
    if (searchBtn) {
        searchBtn.addEventListener("click", () => {
            openOfficeMenu(true);
        });
    }

    if (officeSearch) {
        officeSearch.addEventListener("input", () => {
            filterOffices(officeSearch.value);
        });
        officeSearch.addEventListener("keydown", event => {
            const list = visibleOptions();
            if (event.key === "ArrowDown") {
                event.preventDefault();
                if (list.length) setActiveOption((activeIndex + 1) % list.length);
            } else if (event.key === "ArrowUp") {
                event.preventDefault();
                if (list.length) setActiveOption((activeIndex - 1 + list.length) % list.length);
            } else if (event.key === "Enter") {
                event.preventDefault();
                if (list.length && activeIndex >= 0) {
                    const chosen = list[activeIndex].getAttribute("data-office-option") || "";
                    setEmployeeOffice(chosen);
                    closeOfficeMenu();
                    officeTrigger?.focus();
                }
            } else if (event.key === "Escape") {
                event.preventDefault();
                closeOfficeMenu();
                officeTrigger?.focus();
            }
        });
    }

    officeOptions.forEach(opt => {
        opt.addEventListener("click", () => {
            const chosen = opt.getAttribute("data-office-option") || "";
            setEmployeeOffice(chosen);
            closeOfficeMenu();
            officeTrigger?.focus();
        });
    });

    document.addEventListener("click", event => {
        if (officeMenu && !officeMenu.hidden && empWrap && !empWrap.contains(event.target)) {
            closeOfficeMenu();
        }
    });

    const officeField = registerForm.querySelector("[data-office-field]");
    const officeDropdownTrigger = registerForm.querySelector("[data-office-dropdown-trigger]");
    const officeDropdownSearchBtn = registerForm.querySelector("[data-office-dropdown-search-btn]");
    const officeTriggerLabel = registerForm.querySelector("[data-office-trigger-text]");
    const officeMegaPanel = registerForm.querySelector("[data-office-mega-panel]");
    const officeMegaClose = registerForm.querySelector("[data-office-mega-close]");
    const officeRadios = Array.from(registerForm.querySelectorAll("[data-office-radio]"));
    const officeLiveSearch = registerForm.querySelector("[data-office-live-search]");
    const officeSearchClear = registerForm.querySelector("[data-office-search-clear]");
    const officeMatrix = registerForm.querySelector("[data-office-matrix]");
    const officeCats = Array.from(registerForm.querySelectorAll("[data-office-cat]"));
    const officeChips = Array.from(registerForm.querySelectorAll("[data-office-chip]"));
    const officeNoMatch = registerForm.querySelector("[data-office-no-match]");

    if (officeRadios.length && officeMegaPanel) {
        const openMegaPanel = (focusSearch = false) => {
            officeMegaPanel.hidden = false;
            if (officeDropdownTrigger) {
                officeDropdownTrigger.setAttribute("aria-expanded", "true");
            }
            if (focusSearch && officeLiveSearch) {
                officeLiveSearch.focus();
                officeLiveSearch.select();
            }
        };

        const closeMegaPanel = () => {
            officeMegaPanel.hidden = true;
            if (officeDropdownTrigger) {
                officeDropdownTrigger.setAttribute("aria-expanded", "false");
            }
        };

        const syncSelectedOfficeUI = () => {
            const picked = officeRadios.find(r => r.checked);
            if (officeTriggerLabel) {
                officeTriggerLabel.textContent = picked ? picked.value : "Select your designated office";
            }
            if (officeDropdownTrigger) {
                officeDropdownTrigger.classList.toggle("is-placeholder", !picked);
            }
            if (picked) {
                showOfficeError("");
            }
        };

        const applyOfficeSearch = rawQuery => {
            const q = String(rawQuery || "").trim().toLowerCase();
            if (officeSearchClear) {
                officeSearchClear.hidden = q === "";
            }
            let totalVisible = 0;
            let visibleCats = 0;
            officeCats.forEach(cat => {
                const chipsInCat = Array.from(cat.querySelectorAll("[data-office-chip]"));
                let catVisible = 0;
                chipsInCat.forEach(chip => {
                    const hay = chip.getAttribute("data-office-haystack") || "";
                    const match = q === "" || hay.includes(q);
                    chip.hidden = !match;
                    if (match) {
                        catVisible++;
                        totalVisible++;
                    }
                });
                cat.hidden = catVisible === 0;
                if (catVisible > 0) visibleCats++;
            });
            if (officeMatrix) {
                officeMatrix.classList.toggle("is-filtered", q !== "" && visibleCats === 1);
            }
            if (officeNoMatch) {
                officeNoMatch.hidden = totalVisible > 0;
            }
        };

        if (officeDropdownTrigger) {
            officeDropdownTrigger.addEventListener("click", () => {
                if (officeMegaPanel.hidden) {
                    openMegaPanel(false);
                } else {
                    closeMegaPanel();
                }
            });
        }

        if (officeDropdownSearchBtn) {
            officeDropdownSearchBtn.addEventListener("click", () => {
                openMegaPanel(true);
            });
        }

        if (officeMegaClose) {
            officeMegaClose.addEventListener("click", () => {
                closeMegaPanel();
                officeDropdownTrigger?.focus();
            });
        }

        officeRadios.forEach(radio => {
            radio.addEventListener("change", () => {
                syncSelectedOfficeUI();
                // Show the colored checkmark briefly so the selection feels tactile, then collapse cleanly
                window.setTimeout(() => {
                    closeMegaPanel();
                    officeDropdownTrigger?.focus();
                }, 140);
            });
        });

        if (officeLiveSearch) {
            officeLiveSearch.addEventListener("input", () => {
                applyOfficeSearch(officeLiveSearch.value);
            });
            officeLiveSearch.addEventListener("keydown", event => {
                if (event.key === "Enter") {
                    const firstVisible = officeChips.find(ch => !ch.hidden);
                    const radio = firstVisible ? firstVisible.querySelector("[data-office-radio]") : null;
                    if (radio) {
                        event.preventDefault();
                        radio.checked = true;
                        syncSelectedOfficeUI();
                        closeMegaPanel();
                        officeDropdownTrigger?.focus();
                    }
                } else if (event.key === "Escape") {
                    event.preventDefault();
                    if (officeLiveSearch.value !== "") {
                        officeLiveSearch.value = "";
                        applyOfficeSearch("");
                    } else {
                        closeMegaPanel();
                        officeDropdownTrigger?.focus();
                    }
                }
            });
        }

        if (officeSearchClear && officeLiveSearch) {
            officeSearchClear.addEventListener("click", () => {
                officeLiveSearch.value = "";
                applyOfficeSearch("");
                officeLiveSearch.focus();
            });
        }

        document.addEventListener("click", event => {
            if (!officeMegaPanel.hidden && officeField && !officeField.contains(event.target)) {
                closeMegaPanel();
            }
        });

        syncSelectedOfficeUI();

        // Keep submit helper able to open the mega-dropdown if user submits without choosing an office
        registerForm.dataset.hasMegaOffice = "1";
    }

    registerForm.addEventListener("submit", event => {
        if (firstNameInput && firstNameInput.value.trim() === "") {
            event.preventDefault();
            showOfficeError("Enter your first name before continuing.");
            firstNameInput.focus();
            return;
        }
        if (lastNameInput && lastNameInput.value.trim() === "") {
            event.preventDefault();
            showOfficeError("Enter your last name before continuing.");
            lastNameInput.focus();
            return;
        }
        const selectedSex = registerForm.querySelector('input[name="sex"]:checked');
        const anySexInput = registerForm.querySelector('input[name="sex"]');
        if (anySexInput && !selectedSex) {
            event.preventDefault();
            showOfficeError("Select Male or Female before continuing.");
            anySexInput.focus();
            return;
        }
        if (officeRadios.length) {
            const pickedOffice = officeRadios.find(r => r.checked);
            if (!pickedOffice) {
                event.preventDefault();
                showOfficeError("Select your designated office before continuing.");
                if (officeMegaPanel) {
                    officeMegaPanel.hidden = false;
                    officeDropdownTrigger?.setAttribute("aria-expanded", "true");
                }
                (officeLiveSearch || officeRadios[0]).focus();
            }
            return;
        }
        if (roleSelect && roleSelect.value === "personnel") {
            const chosen = officeValue ? officeValue.value.trim() : "";
            const valid = officeOptions.some(opt => (opt.getAttribute("data-office-option") || "") === chosen);
            if (!valid) {
                event.preventDefault();
                showOfficeError("Select your designated office from the list before continuing.");
                openOfficeMenu(true);
            }
        }
    });

    // Initialize state on load (supports back navigation / validation retry prefill).
    syncRoleUI(false);
}

// --- 6. Email Verification: 6-digit OTP box controller ([data-otp-form]) ---
// Keeps six individual single-digit inputs synchronized with the hidden `code` field,
// handling auto-advance, backspace stepping, arrow navigation, and full 6-digit paste.
const otpForm = document.querySelector("[data-otp-form]");
if (otpForm) {
    const digits = Array.from(otpForm.querySelectorAll("[data-otp-digit]"));
    const hiddenCode = otpForm.querySelector("[data-otp-value]");
    const otpError = otpForm.querySelector("[data-otp-error]");

    function showOtpError(message) {
        if (!otpError) return;
        otpError.textContent = message;
        otpError.hidden = !message;
    }

    function syncOtpCode() {
        const joined = digits.map(input => input.value.replace(/\D/g, "").slice(0, 1)).join("");
        if (hiddenCode) hiddenCode.value = joined;
        digits.forEach(input => input.classList.toggle("is-filled", input.value !== ""));
        if (joined.length === digits.length) {
            showOtpError("");
        }
        return joined;
    }

    function fillDigitsFrom(startIndex, rawText) {
        const clean = String(rawText || "").replace(/\D/g, "");
        if (!clean) return;
        const offset = clean.length >= digits.length ? 0 : startIndex;
        for (let i = 0; i < clean.length && offset + i < digits.length; i++) {
            digits[offset + i].value = clean[i];
        }
        syncOtpCode();
        const nextEmpty = digits.findIndex(input => input.value === "");
        const focusIdx = nextEmpty === -1 ? digits.length - 1 : nextEmpty;
        digits[focusIdx]?.focus();
        digits[focusIdx]?.select();
    }

    digits.forEach((input, index) => {
        input.addEventListener("input", () => {
            const cleaned = input.value.replace(/\D/g, "");
            if (cleaned.length > 1) {
                fillDigitsFrom(index, cleaned);
                return;
            }
            input.value = cleaned;
            syncOtpCode();
            if (cleaned && index < digits.length - 1) {
                digits[index + 1].focus();
                digits[index + 1].select();
            }
        });

        input.addEventListener("keydown", event => {
            if (event.key === "Backspace") {
                if (input.value === "" && index > 0) {
                    event.preventDefault();
                    digits[index - 1].value = "";
                    digits[index - 1].focus();
                    syncOtpCode();
                }
            } else if (event.key === "ArrowLeft" && index > 0) {
                event.preventDefault();
                digits[index - 1].focus();
                digits[index - 1].select();
            } else if (event.key === "ArrowRight" && index < digits.length - 1) {
                event.preventDefault();
                digits[index + 1].focus();
                digits[index + 1].select();
            }
        });

        input.addEventListener("paste", event => {
            const pasted = event.clipboardData?.getData("text") || "";
            if (pasted) {
                event.preventDefault();
                fillDigitsFrom(index, pasted);
            }
        });

        input.addEventListener("focus", () => input.select());
    });

    otpForm.addEventListener("submit", event => {
        if (otpForm.dataset.submitting === "1") {
            event.preventDefault();
            return;
        }
        const code = syncOtpCode();
        if (code.length < digits.length) {
            event.preventDefault();
            showOtpError("Enter all 6 digits from your verification code.");
            const otpGrid = otpForm.querySelector(".otp-grid");
            if (otpGrid) {
                otpGrid.classList.remove("is-shaking");
                void otpGrid.offsetWidth;
                otpGrid.classList.add("is-shaking");
            }
            const firstEmpty = digits.find(input => input.value === "") || digits[0];
            firstEmpty?.focus();
            return;
        }
        otpForm.dataset.submitting = "1";
        const submitBtn = event.submitter || otpForm.querySelector('button[type="submit"]:not([form])');
        if (submitBtn) {
            const labelEl = submitBtn.querySelector("[data-btn-label]");
            const loadingText = submitBtn.getAttribute("data-loading-label");
            if (labelEl && loadingText) {
                if (!labelEl.dataset.origLabel) labelEl.dataset.origLabel = labelEl.textContent || "";
                labelEl.textContent = loadingText;
            }
            submitBtn.classList.add("is-submitting");
        }
    });
}

// Guard Sign-In form against mobile double-tap while preserving clicked signin_mode value,
// and display crisp inline spinner feedback on the active submit button.
const signinForm = document.querySelector(".signin-mascot-form");
if (signinForm) {
    signinForm.addEventListener("submit", event => {
        if (signinForm.dataset.submitting === "1") {
            event.preventDefault();
            return;
        }
        const emailField = signinForm.querySelector("#signin-email-input");
        if (emailField && emailField.value.trim() === "") {
            event.preventDefault();
            const box = emailField.closest(".ios-input-box");
            if (box) {
                box.classList.remove("is-shaking");
                void box.offsetWidth;
                box.classList.add("is-shaking");
                window.setTimeout(() => box.classList.remove("is-shaking"), 420);
            }
            emailField.focus();
            return;
        }
        signinForm.dataset.submitting = "1";
        const submitBtn = event.submitter || signinForm.querySelector('button[type="submit"][value="password"]');
        if (submitBtn) {
            const labelEl = submitBtn.querySelector("[data-btn-label]");
            const loadingText = submitBtn.getAttribute("data-loading-label");
            if (labelEl && loadingText) {
                if (!labelEl.dataset.origLabel) labelEl.dataset.origLabel = labelEl.textContent || "";
                labelEl.textContent = loadingText;
            }
            submitBtn.classList.add("is-submitting");
        }
    });

    // Reset loading states cleanly if the user navigates back via browser bfcache.
    window.addEventListener("pageshow", () => {
        delete signinForm.dataset.submitting;
        signinForm.querySelectorAll(".is-submitting").forEach(btn => {
            btn.classList.remove("is-submitting");
            const labelEl = btn.querySelector("[data-btn-label]");
            if (labelEl && labelEl.dataset.origLabel) {
                labelEl.textContent = labelEl.dataset.origLabel;
            }
        });
    });
}

// Smooth fallback page transition on auth links when Cross-Document View Transitions aren't supported.
const authStageEl = document.querySelector("body.auth-page .hero-stage");
if (authStageEl) {
    const supportsNativeVt = typeof CSS !== "undefined" && typeof CSS.supports === "function" && CSS.supports("view-transition-name: auth-sheet");
    const reducedMotion = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    if (!supportsNativeVt && !reducedMotion) {
        authStageEl.querySelectorAll("a.is-hero-cta, a.ios-back-btn").forEach(link => {
            link.addEventListener("click", event => {
                if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) return;
                const href = link.getAttribute("href");
                if (!href) return;
                event.preventDefault();
                authStageEl.classList.add(link.classList.contains("ios-back-btn") ? "is-nav-out-back" : "is-nav-out-forward");
                window.setTimeout(() => { window.location.href = href; }, 135);
            });
        });
    }
    window.addEventListener("pageshow", () => {
        authStageEl.classList.remove("is-nav-out-forward", "is-nav-out-back");
    });
}

// --- 7. Create a Password: live strength meter, checklist, Clear & eye visibility toggles ---
// Mirrors server-side validate_new_password() rules (1 uppercase, 1 number, 8+ chars, match)
// so users get immediate visual feedback while the server remains the authoritative check.
const passwordForm = document.querySelector("[data-password-form]");
if (passwordForm) {
    const pwInput = passwordForm.querySelector("#reg-password");
    const confirmInput = passwordForm.querySelector("#reg-confirm-password");
    const meter = passwordForm.querySelector("[data-pw-meter]");
    const bars = meter ? Array.from(meter.querySelectorAll(".pw-bar")) : [];
    const statusText = passwordForm.querySelector("[data-pw-status]");
    const matchHint = passwordForm.querySelector("[data-pw-match]");
    const pwError = passwordForm.querySelector("[data-pw-error]");
    const ruleEls = {
        upper: passwordForm.querySelector('[data-pw-rule="upper"]'),
        number: passwordForm.querySelector('[data-pw-rule="number"]'),
        length: passwordForm.querySelector('[data-pw-rule="length"]'),
    };

    function showPwError(message) {
        if (!pwError) return;
        pwError.textContent = message;
        pwError.hidden = !message;
    }

    function evaluatePassword() {
        const value = pwInput ? pwInput.value : "";
        const confirm = confirmInput ? confirmInput.value : "";
        const checks = {
            upper: /[A-Z]/.test(value),
            number: /[0-9]/.test(value),
            length: value.length >= 8,
        };
        const score = Number(checks.upper) + Number(checks.number) + Number(checks.length);

        Object.entries(checks).forEach(([key, met]) => {
            if (ruleEls[key]) ruleEls[key].classList.toggle("is-met", met);
        });

        if (meter) {
            const level = value.length === 0 ? "" : (score <= 1 ? "is-weak" : (score === 2 ? "is-fair" : "is-strong"));
            meter.classList.remove("is-weak", "is-fair", "is-strong");
            if (level) meter.classList.add(level);
            const litCount = value.length === 0 ? 0 : Math.max(1, score);
            bars.forEach((bar, i) => bar.classList.toggle("is-lit", i < litCount));
        }

        if (statusText) {
            statusText.classList.toggle("is-strong", score === 3);
            if (score === 3) {
                statusText.textContent = "Strong password — all requirements met.";
            } else if (value.length > 0 && score === 2) {
                statusText.textContent = "Fair password. Must contain:";
            } else {
                statusText.textContent = "Weak password. Must contain:";
            }
        }

        if (matchHint) {
            if (confirm.length === 0) {
                matchHint.hidden = true;
                matchHint.classList.remove("is-matched");
            } else if (value === confirm) {
                matchHint.hidden = false;
                matchHint.textContent = "Passwords match.";
                matchHint.classList.add("is-matched");
            } else {
                matchHint.hidden = false;
                matchHint.textContent = "Passwords do not match yet.";
                matchHint.classList.remove("is-matched");
            }
        }

        return { checks, score, matches: value !== "" && value === confirm };
    }

    // "Clear" buttons reset the field immediately and update strength state.
    passwordForm.querySelectorAll("[data-pw-clear]").forEach(btn => {
        btn.addEventListener("click", () => {
            const targetId = btn.getAttribute("data-pw-clear");
            const input = targetId ? passwordForm.querySelector("#" + targetId) : null;
            if (!input) return;
            input.value = "";
            showPwError("");
            evaluatePassword();
            input.focus();
        });
    });

    let celebratedStrong = false;
    if (pwInput) {
        pwInput.addEventListener("input", () => {
            showPwError("");
            const result = evaluatePassword();
            if (result.score === 3 && !celebratedStrong) {
                celebratedStrong = true;
                window.dispatchEvent(new CustomEvent("mascot:wave"));
            } else if (result.score < 3) {
                celebratedStrong = false;
            }
        });
    }
    if (confirmInput) {
        confirmInput.addEventListener("input", () => {
            showPwError("");
            evaluatePassword();
        });
    }

    passwordForm.addEventListener("submit", event => {
        const result = evaluatePassword();
        if (result.score < 3) {
            event.preventDefault();
            showPwError("Password must include at least 1 uppercase letter, 1 number, and 8 characters.");
            pwInput?.focus();
            return;
        }
        if (!result.matches) {
            event.preventDefault();
            showPwError("Passwords do not match. Re-enter and confirm your password.");
            confirmInput?.focus();
        }
    });

    evaluatePassword();
}

// --- 8. Interactive dual-arm mascot controller ([data-mascot-rig]) ---
// Triggers cheerful greeting waves on page load, click/tap, strong-password completion,
// polite tilt during password entry, and subtle perk-ups while typing email or OTP codes.
const mascotRigs = Array.from(document.querySelectorAll("[data-mascot-rig]"));
if (mascotRigs.length) {
    let waveTimer = 0;
    let reactTimer = 0;
    let lastReactAt = 0;

    function triggerMascotWave() {
        mascotRigs.forEach(rig => {
            rig.classList.remove("is-reacting", "is-waving");
            void rig.offsetWidth;
            rig.classList.add("is-waving");
        });
        window.clearTimeout(waveTimer);
        waveTimer = window.setTimeout(() => {
            mascotRigs.forEach(rig => rig.classList.remove("is-waving"));
        }, 1100);
    }

    function triggerMascotReact() {
        const now = Date.now();
        if (now - lastReactAt < 1100) return;
        lastReactAt = now;
        mascotRigs.forEach(rig => {
            if (rig.classList.contains("is-waving")) return;
            rig.classList.remove("is-reacting");
            void rig.offsetWidth;
            rig.classList.add("is-reacting");
        });
        window.clearTimeout(reactTimer);
        reactTimer = window.setTimeout(() => {
            mascotRigs.forEach(rig => rig.classList.remove("is-reacting"));
        }, 620);
    }

    const mascotBubble = document.querySelector("[data-mascot-bubble]");
    const bubbleLines = mascotBubble
        ? [mascotBubble.textContent?.trim() || "Hello!", "Hi there!", "Stay healthy!", "Ready to sign in!"]
        : [];
    let bubbleIdx = 0;

    mascotRigs.forEach(rig => {
        rig.addEventListener("click", () => {
            triggerMascotWave();
            if (mascotBubble && bubbleLines.length > 1) {
                bubbleIdx = (bubbleIdx + 1) % bubbleLines.length;
                mascotBubble.textContent = bubbleLines[bubbleIdx];
                mascotBubble.classList.remove("is-pop");
                void mascotBubble.offsetWidth;
                mascotBubble.classList.add("is-pop");
            }
        });
    });

    window.addEventListener("mascot:wave", triggerMascotWave);

    // Friendly greeting hop & wave right after the screen opens so motion is immediately noticeable.
    window.setTimeout(triggerMascotWave, 140);

    // Encouraging perk-up when focusing or typing into email, OTP, or onboarding inputs.
    document.querySelectorAll("#signin-email-input, #deped-email-local, [data-otp-digit], #reg-password, #reg-confirm-password").forEach(input => {
        input.addEventListener("input", triggerMascotReact);
    });

    // Polite attentive tilt, auto-reveal Clear button, and Caps Lock hint on sign-in password.
    const signinPw = document.getElementById("signin-password");
    if (signinPw) {
        const pwField = signinPw.closest(".ios-field");
        const pwClearBtn = pwField ? pwField.querySelector("[data-pw-clear]") : null;
        const capsHint = pwField ? pwField.querySelector("[data-caps-hint]") : null;

        const syncPwClear = () => {
            if (!pwField) return;
            const hasVal = signinPw.value.length > 0;
            pwField.classList.toggle("has-pw-value", hasVal);
            if (pwClearBtn) pwClearBtn.tabIndex = hasVal ? 0 : -1;
        };

        const syncCapsLock = event => {
            if (!capsHint || typeof event.getModifierState !== "function") return;
            capsHint.hidden = !event.getModifierState("CapsLock");
        };

        signinPw.addEventListener("focus", () => {
            mascotRigs.forEach(rig => rig.classList.add("is-pw-focus"));
            syncPwClear();
        });
        signinPw.addEventListener("blur", () => {
            mascotRigs.forEach(rig => rig.classList.remove("is-pw-focus"));
            if (capsHint) capsHint.hidden = true;
            syncPwClear();
        });
        signinPw.addEventListener("input", () => {
            syncPwClear();
            triggerMascotReact();
        });
        signinPw.addEventListener("change", syncPwClear);
        signinPw.addEventListener("keydown", syncCapsLock);
        signinPw.addEventListener("keyup", syncCapsLock);
        signinPw.addEventListener("animationstart", event => {
            if (event.animationName === "iosAutofillDetect") syncPwClear();
        });
        syncPwClear();
        window.setTimeout(syncPwClear, 260);
    }

    // Celebrate briefly when submitting the sign-in form.
    if (signinForm) {
        signinForm.addEventListener("submit", triggerMascotWave);
    }
}

// --- 9. Interactive pill-tab chart switcher ([data-chart-tabs]) ---
// Lets users switch the Analytics capsule bar chart views cleanly without inline scripts or page reloads.
document.querySelectorAll("[data-chart-tabs]").forEach(container => {
    const tabs = Array.from(container.querySelectorAll("[data-chart-tab]"));
    const panels = Array.from(container.querySelectorAll("[data-chart-panel]"));
    if (!tabs.length || !panels.length) return;

    tabs.forEach(tab => {
        tab.addEventListener("click", () => {
            const target = tab.getAttribute("data-chart-tab");
            tabs.forEach(btn => {
                const active = btn === tab;
                btn.classList.toggle("is-active", active);
                btn.setAttribute("aria-selected", active ? "true" : "false");
            });
            panels.forEach(panel => {
                const show = panel.getAttribute("data-chart-panel") === target;
                panel.hidden = !show;
            });
        });
    });
});

// --- 10. Employee Pre-Consultation Check-In: Exclusive "None of these" + Live Red-Flag Alert ---
// Works progressively: server-side validation & <noscript> banner enforce identical rules without JS.
document.querySelectorAll("[data-exclusive-group]").forEach(group => {
    const noneBox = group.querySelector("[data-exclusive-none]");
    const items = Array.from(group.querySelectorAll("[data-exclusive-item]"));
    if (!noneBox || !items.length) return;

    noneBox.addEventListener("change", () => {
        if (noneBox.checked) {
            items.forEach(box => {
                if (box.checked) {
                    box.checked = false;
                    box.dispatchEvent(new Event("change", { bubbles: true }));
                }
            });
        }
    });

    items.forEach(box => {
        box.addEventListener("change", () => {
            if (box.checked && noneBox.checked) {
                noneBox.checked = false;
            }
        });
    });
});

const checkinForm = document.querySelector("[data-checkin-form]");
const redFlagBanner = document.querySelector("[data-redflag-banner]");
if (checkinForm && redFlagBanner) {
    const redFlagBoxes = Array.from(checkinForm.querySelectorAll("[data-redflag]"));
    const initiallyVisible = !redFlagBanner.hidden;
    function syncRedFlagBanner() {
        const anyFlag = redFlagBoxes.some(box => box.checked);
        redFlagBanner.hidden = !(anyFlag || (initiallyVisible && redFlagBoxes.length === 0));
    }
    redFlagBoxes.forEach(box => box.addEventListener("change", syncRedFlagBanner));
}

// --- 11. Shared Password Visibility Toggle & Clear Button (Sign In & Create Account) ---
document.querySelectorAll("[data-pw-clear]").forEach(btn => {
    if (btn.closest("[data-password-form]")) return;
    btn.addEventListener("click", () => {
        const targetId = btn.getAttribute("data-pw-clear");
        const input = targetId ? document.getElementById(targetId) : null;
        if (!input) return;
        input.value = "";
        input.dispatchEvent(new Event("input", { bubbles: true }));
        input.focus();
    });
});

document.querySelectorAll("[data-pw-toggle]").forEach(btn => {
    btn.addEventListener("click", () => {
        const targetId = btn.getAttribute("data-pw-toggle");
        const input = targetId ? document.getElementById(targetId) : null;
        if (!input) return;
        const reveal = input.type === "password";
        input.type = reveal ? "text" : "password";
        btn.setAttribute("aria-pressed", reveal ? "true" : "false");
        btn.setAttribute("aria-label", reveal ? "Hide password" : "Show password");
        const showIcon = btn.querySelector(".pw-eye-show");
        const hideIcon = btn.querySelector(".pw-eye-hide");
        if (showIcon) showIcon.hidden = reveal;
        if (hideIcon) hideIcon.hidden = !reveal;
        btn.classList.remove("is-toggled");
        void btn.offsetWidth;
        btn.classList.add("is-toggled");
        input.focus();
        window.dispatchEvent(new CustomEvent("mascot:wave"));
    });
});

// --- 12. Spatial MedTech Anatomy Hotspot Controller ([data-spatial-stage]) ---
// Clicking an organ hotspot activates its pin and filters/focuses matching finding cards on the right.
document.querySelectorAll("[data-spatial-stage]").forEach(stage => {
    const pins = Array.from(stage.querySelectorAll("[data-anatomy-pin]"));
    const cards = Array.from(stage.querySelectorAll("[data-finding-system]"));
    const resets = Array.from(stage.querySelectorAll("[data-anatomy-reset]"));
    const emptyNote = stage.querySelector("[data-anatomy-empty]");
    const findingsTab = stage.querySelector('[data-chart-tab="findings"]');
    if (!pins.length) return;

    let activeFilter = "";

    function applyFilter(system) {
        activeFilter = system;
        pins.forEach(pin => {
            const sys = pin.getAttribute("data-anatomy-pin") || "";
            const match = system !== "" ? sys === system : sys === "cardio";
            pin.classList.toggle("is-active", match);
            pin.setAttribute("aria-pressed", match ? "true" : "false");
        });
        if (!cards.length) return;
        let visible = 0;
        cards.forEach(card => {
            const show = system === "" || card.getAttribute("data-finding-system") === system;
            card.hidden = !show;
            if (show) visible++;
        });
        if (emptyNote) {
            emptyNote.hidden = visible > 0 || system === "";
        }
        resets.forEach(btn => {
            if (btn.classList.contains("sp-dock-reset")) {
                btn.hidden = system === "";
            }
        });
    }

    pins.forEach(pin => {
        pin.addEventListener("click", () => {
            const sys = pin.getAttribute("data-anatomy-pin") || "";
            if (findingsTab) findingsTab.click();
            applyFilter(activeFilter === sys ? "" : sys);
        });
    });

    resets.forEach(btn => {
        btn.addEventListener("click", () => applyFilter(""));
    });
});

// --- 13. Consultation Quick-Reply Chips ([data-quick-reply]) ---
// Inserts a suggested clinic or employee message cleanly into the pill composer without inline JS.
document.querySelectorAll("[data-chat-composer-scope]").forEach(scope => {
    const input = scope.querySelector("[data-chat-input]");
    if (!input) return;
    scope.querySelectorAll("[data-quick-reply]").forEach(chip => {
        chip.addEventListener("click", () => {
            const text = chip.getAttribute("data-quick-reply") || "";
            if (!text) return;
            input.value = text;
            input.focus();
            input.setSelectionRange(text.length, text.length);
        });
    });
});

// --- 14. Auto-Center Active Mobile Bottom-Dock Tab ---
// On phones (<= 640px), gently scroll the active clinic bottom-dock item into view on load.
if (window.matchMedia && window.matchMedia("(max-width: 640px)").matches) {
    const activeDockItem = document.querySelector('.topbar-nav .topbar-pill[aria-current="page"]');
    if (activeDockItem && typeof activeDockItem.scrollIntoView === "function") {
        activeDockItem.scrollIntoView({ inline: "center", block: "nearest", behavior: "instant" });
    }
}

// --- 15. Division Queue Accordion Toggle & Instant Office Selector (?page=reports) ---
document.querySelectorAll("[data-toggle-divisions]").forEach(btn => {
    const group = document.querySelector("[data-division-accordion-group]");
    if (!group) return;
    btn.addEventListener("click", () => {
        const panels = Array.from(group.querySelectorAll("details.division-group"));
        const shouldOpen = btn.getAttribute("data-toggle-divisions") === "expand";
        panels.forEach(d => { d.open = shouldOpen; });
        btn.setAttribute("data-toggle-divisions", shouldOpen ? "collapse" : "expand");
        btn.textContent = shouldOpen ? "Collapse all" : "Expand all";
    });
});

document.querySelectorAll(".reports-office-select").forEach(sel => {
    sel.addEventListener("change", () => {
        if (sel.form) {
            sel.form.submit();
        }
    });
});

// --- 16. Interactive Avatar Studio (Photo Crop, 7 Live Filters & Customizable Vector Animal Avatars) ---
(function initAvatarStudio() {
    const modal = document.querySelector("[data-avatar-studio]");
    if (!modal) return;

    const form = modal.querySelector("[data-avs-form]");
    const canvas = modal.querySelector("[data-avs-canvas]");
    const stageFrame = modal.querySelector("[data-avs-stage]");
    const emptyOverlay = modal.querySelector("[data-avs-empty]");
    const captionEl = modal.querySelector("[data-avs-caption]");
    const shuffleBtn = modal.querySelector("[data-avs-shuffle]");
    const statusEl = modal.querySelector("[data-avs-status]");
    const saveBtn = modal.querySelector("[data-avs-save]");
    const closeBtns = modal.querySelectorAll("[data-avs-close]");
    const modeTabs = modal.querySelectorAll("[data-avs-tab]");
    const panels = modal.querySelectorAll("[data-avs-panel]");
    const animalPanel = modal.querySelector('[data-avs-panel="animal"]');

    // Photo controls
    const fileInput = modal.querySelector("[data-avs-file]");
    const pickLabel = modal.querySelector("[data-avs-pick-label]");
    const loadCurrentBtn = modal.querySelector("[data-avs-load-current]");
    const zoomInput = modal.querySelector("[data-avs-zoom]");
    const zoomValEl = modal.querySelector("[data-avs-zoom-val]");
    const rotateBtn = modal.querySelector("[data-avs-rotate]");
    const flipBtn = modal.querySelector("[data-avs-flip]");
    const resetBtn = modal.querySelector("[data-avs-reset]");
    const filterBtns = modal.querySelectorAll("[data-avs-filter]");
    const filterLabelEl = modal.querySelector("[data-avs-filter-label]");

    // Animal controls
    const speciesBtns = modal.querySelectorAll("[data-avs-species]");
    const speciesLabelEl = modal.querySelector("[data-avs-species-label]");
    const coatBtns = modal.querySelectorAll("[data-avs-coat]");
    const coatLabelEl = modal.querySelector("[data-avs-coat-label]");
    const bgBtns = modal.querySelectorAll("[data-avs-bg]");
    const bgLabelEl = modal.querySelector("[data-avs-bg-label]");
    const moodBtns = modal.querySelectorAll("[data-avs-mood]");
    const accBtns = modal.querySelectorAll("[data-avs-acc]");

    const ctx = canvas ? canvas.getContext("2d") : null;
    if (!ctx || !canvas) return;

    const SIZE = 512;
    const MAX_BYTES = 10 * 1024 * 1024;
    const currentAvatarUrl = (modal.getAttribute("data-current-avatar") || "").trim();

    const FILTERS = {
        original: { label: "Original", css: "none" },
        studio:   { label: "Studio", css: "brightness(1.06) contrast(1.09) saturate(1.06)" },
        warm:     { label: "Warm Gold", css: "brightness(1.04) contrast(1.05) saturate(1.16) sepia(0.18)" },
        cool:     { label: "Cool Crisp", css: "brightness(1.04) contrast(1.08) saturate(0.92) hue-rotate(-10deg)" },
        vivid:    { label: "Vivid", css: "contrast(1.12) saturate(1.32)" },
        noir:     { label: "Noir B&W", css: "grayscale(1) contrast(1.2) brightness(1.03)" },
        fade:     { label: "Fade Film", css: "contrast(0.88) brightness(1.08) saturate(0.82) sepia(0.12)" },
    };

    const BACKDROPS = {
        sky:      { label: "Sky", inner: "#e0f2fe", outer: "#60a5fa", shirt: "#1e3a8a", shirtTrim: "#93c5fd" },
        royal:    { label: "DepEd Blue", inner: "#3b82f6", outer: "#172554", shirt: "#f8fafc", shirtTrim: "#fbbf24" },
        sun:      { label: "Sun Gold", inner: "#fef9c3", outer: "#f59e0b", shirt: "#1e3a8a", shirtTrim: "#fde68a" },
        mint:     { label: "Clinic Mint", inner: "#d1fae5", outer: "#10b981", shirt: "#134e4a", shirtTrim: "#a7f3d0" },
        peach:    { label: "Warm Peach", inner: "#ffedd5", outer: "#fb923c", shirt: "#7c2d12", shirtTrim: "#fed7aa" },
        lilac:    { label: "Soft Lilac", inner: "#f3e8ff", outer: "#a855f7", shirt: "#3b0764", shirtTrim: "#e9d5ff" },
        stone:    { label: "Warm Linen", inner: "#fafaf9", outer: "#d6d3d1", shirt: "#27272a", shirtTrim: "#e4e4e7" },
        obsidian: { label: "Obsidian", inner: "#3f3f46", outer: "#121215", shirt: "#2563eb", shirtTrim: "#93c5fd" },
    };

    const SPECIES = {
        cow: {
            label: "Cow",
            coats: [
                { name: "Holstein", base: "#fbfbfa", shade: "#e6e4de", spot: "#26282e", innerEar: "#f7b9c4", snout: "#f9d6d0", snoutShade: "#e8b4ac", horn: "#efe1c6", nose: "#523a3c", blush: "rgba(244,114,142,0.34)" },
                { name: "Brown Swiss", base: "#f4e7d6", shade: "#dfd0bc", spot: "#835432", innerEar: "#f3b8b2", snout: "#f0c9b4", snoutShade: "#d9a992", horn: "#e6d2b3", nose: "#4a2c1d", blush: "rgba(232,115,115,0.32)" },
                { name: "Highland", base: "#dfa76a", shade: "#c5874a", spot: "#935425", innerEar: "#f2b8a8", snout: "#f3d1b3", snoutShade: "#d9b08e", horn: "#f2e5ce", nose: "#4b2c1a", blush: "rgba(229,105,105,0.30)", fluffy: true },
                { name: "Strawberry", base: "#fdf0f5", shade: "#f3d8e4", spot: "#d47395", innerEar: "#f9b4cb", snout: "#fbd9e2", snoutShade: "#e8b3c3", horn: "#f8ebd2", nose: "#6e334b", blush: "rgba(236,72,153,0.28)" },
            ],
        },
        cat: {
            label: "Cat",
            coats: [
                { name: "Ginger Tabby", base: "#f4ae57", shade: "#de8d33", accent: "#b85a18", muzzle: "#fff4e4", innerEar: "#f9b4be", nose: "#e8788a", blush: "rgba(244,114,142,0.32)", pattern: "tabby" },
                { name: "Tuxedo", base: "#272830", shade: "#18191f", accent: "#121318", muzzle: "#f8fafc", innerEar: "#f5aeb9", nose: "#f48fa1", blush: "rgba(244,114,142,0.28)", pattern: "tuxedo" },
                { name: "Calico", base: "#fbf7f0", shade: "#ebe3d6", accent: "#e07b39", accent2: "#2c2a29", muzzle: "#ffffff", innerEar: "#f8b8c2", nose: "#ea7f90", blush: "rgba(244,114,142,0.30)", pattern: "calico" },
                { name: "Russian Blue", base: "#8e9eb2", shade: "#708094", accent: "#505f72", muzzle: "#dbe4ee", innerEar: "#eab4be", nose: "#4b5563", blush: "rgba(244,114,142,0.26)", pattern: "tabby" },
            ],
        },
        dog: {
            label: "Dog",
            coats: [
                { name: "Golden", base: "#ecc079", shade: "#d49f52", ear: "#bc8135", muzzle: "#fdf3e1", innerEar: "#dfa27a", nose: "#2b211c", blush: "rgba(244,114,142,0.28)", earType: "floppy" },
                { name: "Corgi", base: "#e39848", shade: "#ca7b2c", ear: "#d58636", muzzle: "#fffaf2", innerEar: "#f6b7b2", nose: "#261f1d", blush: "rgba(244,114,142,0.30)", earType: "perky", blaze: true },
                { name: "Husky", base: "#535f70", shade: "#3b4554", ear: "#3e4858", muzzle: "#f8fafc", innerEar: "#e5b8bf", nose: "#1f242c", blush: "rgba(244,114,142,0.24)", earType: "perky", mask: true },
                { name: "Chocolate Lab", base: "#7b4e33", shade: "#603922", ear: "#4d2b18", muzzle: "#a77453", innerEar: "#946146", nose: "#26150d", blush: "rgba(244,114,142,0.24)", earType: "floppy" },
            ],
        },
        fox: {
            label: "Fox",
            coats: [
                { name: "Red Fox", base: "#e66a2c", shade: "#c95119", tip: "#272424", cheek: "#fff7ed", innerEar: "#f7d4be", nose: "#241e1d", blush: "rgba(244,114,142,0.28)" },
                { name: "Arctic", base: "#f4f7fb", shade: "#dfe7f0", tip: "#94a3b8", cheek: "#ffffff", innerEar: "#e2e8f0", nose: "#334155", blush: "rgba(147,197,253,0.40)" },
                { name: "Fennec", base: "#e7bf8e", shade: "#cfa16b", tip: "#b5814b", cheek: "#fff8ec", innerEar: "#f7c7b7", nose: "#4a3326", blush: "rgba(244,114,142,0.30)" },
                { name: "Cinnamon", base: "#a64a38", shade: "#863425", tip: "#2e1c18", cheek: "#fceee4", innerEar: "#e8b9a9", nose: "#271714", blush: "rgba(244,114,142,0.26)" },
            ],
        },
        panda: {
            label: "Panda",
            coats: [
                { name: "Giant Panda", base: "#fafaf9", shade: "#e7e5e4", patch: "#20232a", ear: "#20232a", cheek: "#ffffff", nose: "#1d1f24", blush: "rgba(244,114,142,0.32)", redMode: false },
                { name: "Red Panda", base: "#c85b2c", shade: "#a8441b", patch: "#402116", ear: "#402116", cheek: "#fff4e6", nose: "#291811", blush: "rgba(244,114,142,0.28)", redMode: true },
                { name: "Latte Bear", base: "#f6eee2", shade: "#e2d4c0", patch: "#604838", ear: "#604838", cheek: "#fdf8f0", nose: "#3c2b20", blush: "rgba(244,114,142,0.30)", redMode: false },
                { name: "Midnight", base: "#eef2ff", shade: "#d8e0f5", patch: "#1e293b", ear: "#1e293b", cheek: "#f8fafc", nose: "#0f172a", blush: "rgba(129,140,248,0.32)", redMode: false },
            ],
        },
        bunny: {
            label: "Bunny",
            coats: [
                { name: "Snow", base: "#fbfbfa", shade: "#eae7e1", innerEar: "#f9b7cc", cheek: "#ffffff", nose: "#ec7f9b", blush: "rgba(244,114,142,0.34)" },
                { name: "Caramel", base: "#e5c4a1", shade: "#cc9f74", innerEar: "#f4b9b4", cheek: "#fbf2e7", nose: "#b56a62", blush: "rgba(244,114,142,0.30)" },
                { name: "Silver Mist", base: "#cbd5e1", shade: "#aebbc9", innerEar: "#f3b7c6", cheek: "#f1f5f9", nose: "#d87d95", blush: "rgba(244,114,142,0.28)" },
                { name: "Lavender", base: "#ede7fe", shade: "#d8ccfb", innerEar: "#f5b8d4", cheek: "#faf8ff", nose: "#d475a6", blush: "rgba(232,121,249,0.26)" },
            ],
        },
    };

    const state = {
        mode: "photo",
        img: null,
        blobUrl: "",
        zoom: 1,
        offsetX: 0,
        offsetY: 0,
        rot: 0,
        flipX: false,
        filter: "original",
        species: "cow",
        coat: 0,
        bg: "sky",
        mood: "happy",
        acc: "none",
        saving: false,
        dragging: false,
        dragStartX: 0,
        dragStartY: 0,
        dragOriginX: 0,
        dragOriginY: 0,
        lastFocus: null,
    };

    function setStatus(msg, isError) {
        if (!statusEl) return;
        statusEl.textContent = msg || "";
        statusEl.classList.toggle("is-error", !!isError);
    }

    function clampOffsets() {
        if (!state.img) {
            state.offsetX = 0;
            state.offsetY = 0;
            return;
        }
        const nw = state.img.naturalWidth || state.img.width || 1;
        const nh = state.img.naturalHeight || state.img.height || 1;
        const swapped = (state.rot % 180) !== 0;
        const rw = swapped ? nh : nw;
        const rh = swapped ? nw : nh;
        const baseScale = Math.max(SIZE / rw, SIZE / rh);
        const maxX = Math.max(0, (rw * baseScale * state.zoom - SIZE) / 2);
        const maxY = Math.max(0, (rh * baseScale * state.zoom - SIZE) / 2);
        state.offsetX = Math.max(-maxX, Math.min(maxX, state.offsetX));
        state.offsetY = Math.max(-maxY, Math.min(maxY, state.offsetY));
    }

    function applyPixelFilterFallback(filterId) {
        if (filterId === "original") return;
        try {
            const imgData = ctx.getImageData(0, 0, SIZE, SIZE);
            const d = imgData.data;
            for (let i = 0; i < d.length; i += 4) {
                let r = d[i], g = d[i + 1], b = d[i + 2];
                if (filterId === "noir") {
                    const lum = 0.299 * r + 0.587 * g + 0.114 * b;
                    const c = (lum - 128) * 1.18 + 132;
                    r = g = b = c;
                } else if (filterId === "warm") {
                    r = r * 1.09 + 6;
                    g = g * 1.03 + 2;
                    b = b * 0.92;
                } else if (filterId === "cool") {
                    r = r * 0.94;
                    g = g * 1.02 + 2;
                    b = b * 1.10 + 5;
                } else if (filterId === "vivid") {
                    const avg = (r + g + b) / 3;
                    r = avg + (r - avg) * 1.32;
                    g = avg + (g - avg) * 1.32;
                    b = avg + (b - avg) * 1.32;
                } else if (filterId === "fade") {
                    r = r * 0.86 + 24;
                    g = g * 0.86 + 22;
                    b = b * 0.84 + 24;
                } else if (filterId === "studio") {
                    r = (r - 128) * 1.08 + 135;
                    g = (g - 128) * 1.08 + 135;
                    b = (b - 128) * 1.08 + 135;
                }
                d[i] = Math.max(0, Math.min(255, r));
                d[i + 1] = Math.max(0, Math.min(255, g));
                d[i + 2] = Math.max(0, Math.min(255, b));
            }
            ctx.putImageData(imgData, 0, 0);
        } catch {
            // Skip pixel manipulation if image cannot be read.
        }
    }

    function drawPhoto() {
        ctx.save();
        ctx.filter = "none";
        ctx.fillStyle = "#e8ecf2";
        ctx.fillRect(0, 0, SIZE, SIZE);

        if (!state.img) {
            ctx.restore();
            return;
        }
        clampOffsets();
        const nw = state.img.naturalWidth || state.img.width || 1;
        const nh = state.img.naturalHeight || state.img.height || 1;
        const swapped = (state.rot % 180) !== 0;
        const rw = swapped ? nh : nw;
        const rh = swapped ? nw : nh;
        const baseScale = Math.max(SIZE / rw, SIZE / rh);
        const drawW = nw * baseScale * state.zoom;
        const drawH = nh * baseScale * state.zoom;

        const fSpec = FILTERS[state.filter] || FILTERS.original;
        const supportsCtxFilter = typeof ctx.filter === "string";
        if (supportsCtxFilter) {
            ctx.filter = fSpec.css;
        }

        ctx.translate(SIZE / 2 + state.offsetX, SIZE / 2 + state.offsetY);
        if (state.flipX) ctx.scale(-1, 1);
        ctx.rotate((state.rot * Math.PI) / 180);
        ctx.drawImage(state.img, -drawW / 2, -drawH / 2, drawW, drawH);
        ctx.restore();

        if (!supportsCtxFilter && state.filter !== "original") {
            applyPixelFilterFallback(state.filter);
        }
    }

    // --- Vector Canvas2D Animal Avatar Renderer (512x512) ---
    function fillEllipse(x, y, rx, ry, rot, fill) {
        ctx.save();
        ctx.beginPath();
        ctx.ellipse(x, y, rx, ry, rot || 0, 0, Math.PI * 2);
        ctx.fillStyle = fill;
        ctx.fill();
        ctx.restore();
    }

    function traceRoundRect(x, y, w, h, r) {
        const rad = Array.isArray(r) ? r : [r, r, r, r];
        const [tl, tr, br, bl] = rad;
        ctx.beginPath();
        ctx.moveTo(x + tl, y);
        ctx.lineTo(x + w - tr, y);
        ctx.quadraticCurveTo(x + w, y, x + w, y + tr);
        ctx.lineTo(x + w, y + h - br);
        ctx.quadraticCurveTo(x + w, y + h, x + w - br, y + h);
        ctx.lineTo(x + bl, y + h);
        ctx.quadraticCurveTo(x, y + h, x, y + h - bl);
        ctx.lineTo(x, y + tl);
        ctx.quadraticCurveTo(x, y, x + tl, y);
        ctx.closePath();
    }

    function drawStudioBackdrop(bgSpec) {
        const grad = ctx.createRadialGradient(SIZE * 0.36, SIZE * 0.24, 30, SIZE * 0.5, SIZE * 0.52, SIZE * 0.72);
        grad.addColorStop(0, bgSpec.inner);
        grad.addColorStop(1, bgSpec.outer);
        ctx.fillStyle = grad;
        ctx.fillRect(0, 0, SIZE, SIZE);

        // Soft studio softbox arc at upper-left
        const glow = ctx.createRadialGradient(135, 110, 10, 150, 120, 210);
        glow.addColorStop(0, "rgba(255,255,255,0.28)");
        glow.addColorStop(1, "rgba(255,255,255,0)");
        ctx.fillStyle = glow;
        ctx.fillRect(0, 0, SIZE, SIZE);
    }

    function drawTorso(bgSpec, neckColor) {
        // Neck shadow
        fillEllipse(256, 396, 48, 34, 0, neckColor);
        // Rounded portrait shoulders
        ctx.save();
        ctx.beginPath();
        ctx.moveTo(96, 520);
        ctx.bezierCurveTo(104, 428, 170, 398, 256, 398);
        ctx.bezierCurveTo(342, 398, 408, 428, 416, 520);
        ctx.closePath();
        ctx.fillStyle = bgSpec.shirt;
        ctx.fill();

        // Crisp curved collar trim
        ctx.beginPath();
        ctx.ellipse(256, 402, 56, 22, 0, 0, Math.PI);
        ctx.strokeStyle = bgSpec.shirtTrim;
        ctx.lineWidth = 7;
        ctx.lineCap = "round";
        ctx.stroke();
        ctx.restore();
    }

    function drawEyes(lx, rx, y, mood, blushColor, isDarkCoat) {
        // Soft cheek blush
        if (blushColor) {
            const bScale = mood === "cozy" ? 1.18 : 1;
            fillEllipse(lx - 26, y + 36, 24 * bScale, 14 * bScale, 0, blushColor);
            fillEllipse(rx + 26, y + 36, 24 * bScale, 14 * bScale, 0, blushColor);
        }

        const ink = isDarkCoat ? "#111318" : "#1f232b";
        const drawOpenEye = (cx, cy, coolHalf) => {
            ctx.save();
            // Subtle pale rim on very dark coats so eyes always sparkle
            if (isDarkCoat) {
                ctx.beginPath();
                ctx.arc(cx, cy, 17, 0, Math.PI * 2);
                ctx.fillStyle = "rgba(255,255,255,0.16)";
                ctx.fill();
            }
            ctx.beginPath();
            ctx.arc(cx, cy, 14.5, 0, Math.PI * 2);
            ctx.fillStyle = ink;
            ctx.fill();

            // Primary + secondary glossy catchlights
            ctx.beginPath();
            ctx.arc(cx - 4.5, cy - 4.5, 5, 0, Math.PI * 2);
            ctx.fillStyle = "#ffffff";
            ctx.fill();

            ctx.beginPath();
            ctx.arc(cx + 4.5, cy + 4.5, 2.2, 0, Math.PI * 2);
            ctx.fillStyle = "rgba(255,255,255,0.85)";
            ctx.fill();

            if (coolHalf) {
                // Sleek top eyelid line
                ctx.beginPath();
                ctx.moveTo(cx - 19, cy - 8);
                ctx.quadraticCurveTo(cx, cy - 13, cx + 19, cy - 7);
                ctx.strokeStyle = isDarkCoat ? "#f8fafc" : "#1f232b";
                ctx.lineWidth = 5;
                ctx.lineCap = "round";
                ctx.stroke();
            }
            ctx.restore();
        };

        const drawArcEye = (cx, cy) => {
            ctx.save();
            ctx.beginPath();
            ctx.arc(cx, cy + 4, 15, Math.PI * 1.12, Math.PI * 1.88);
            ctx.strokeStyle = isDarkCoat ? "#f8fafc" : "#1f232b";
            ctx.lineWidth = 6;
            ctx.lineCap = "round";
            ctx.stroke();
            ctx.restore();
        };

        if (mood === "cozy") {
            drawArcEye(lx, y);
            drawArcEye(rx, y);
        } else if (mood === "wink") {
            drawOpenEye(lx, y, false);
            drawArcEye(rx, y);
        } else if (mood === "cool") {
            drawOpenEye(lx, y, true);
            drawOpenEye(rx, y, true);
        } else {
            drawOpenEye(lx, y, false);
            drawOpenEye(rx, y, false);
        }
    }

    function drawCow(coat, mood) {
        // Cute curved cream horns behind ears
        const drawHorn = (dir) => {
            ctx.save();
            ctx.beginPath();
            ctx.moveTo(256 + dir * 70, 160);
            ctx.quadraticCurveTo(256 + dir * 106, 134, 256 + dir * 94, 96);
            ctx.quadraticCurveTo(256 + dir * 72, 114, 256 + dir * 48, 146);
            ctx.closePath();
            ctx.fillStyle = coat.horn;
            ctx.fill();
            ctx.strokeStyle = "rgba(92,70,48,0.18)";
            ctx.lineWidth = 3;
            ctx.stroke();
            ctx.restore();
        };
        drawHorn(-1);
        drawHorn(1);

        // Floppy horizontal cow ears
        const drawEar = (dir) => {
            ctx.save();
            ctx.translate(256 + dir * 134, 204);
            ctx.rotate(dir * 0.28);
            fillEllipse(0, 0, 56, 30, 0, coat.base);
            fillEllipse(0, 3, 38, 16, 0, coat.innerEar);
            ctx.restore();
        };
        drawEar(-1);
        drawEar(1);

        // Rounded head path (clipped for crisp dairy spots!)
        const traceHead = () => {
            ctx.beginPath();
            ctx.moveTo(256, 128);
            ctx.bezierCurveTo(346, 128, 386, 188, 380, 274);
            ctx.bezierCurveTo(374, 344, 326, 392, 256, 392);
            ctx.bezierCurveTo(186, 392, 138, 344, 132, 274);
            ctx.bezierCurveTo(126, 188, 166, 128, 256, 128);
            ctx.closePath();
        };

        ctx.save();
        traceHead();
        ctx.fillStyle = coat.base;
        ctx.fill();

        // Clip dairy spots & soft chin shading cleanly inside head silhouette
        ctx.clip();
        // Bottom ambient shade
        fillEllipse(256, 394, 150, 52, 0, coat.shade);

        // Organic dairy spots (placed clear of both eyes for crisp contrast)
        fillEllipse(180, 162, 66, 48, -0.35, coat.spot);
        fillEllipse(136, 224, 34, 28, 0.25, coat.spot);
        fillEllipse(356, 276, 42, 34, 0.35, coat.spot);

        if (coat.fluffy) {
            // Adorable Highland fluffy bangs
            ctx.beginPath();
            ctx.moveTo(174, 156);
            ctx.quadraticCurveTo(212, 206, 252, 178);
            ctx.quadraticCurveTo(294, 208, 336, 156);
            ctx.lineTo(320, 118);
            ctx.lineTo(190, 118);
            ctx.closePath();
            ctx.fillStyle = coat.spot;
            ctx.fill();
        }
        ctx.restore();

        // Top little tuft
        ctx.save();
        ctx.beginPath();
        ctx.moveTo(234, 132);
        ctx.quadraticCurveTo(252, 102, 266, 128);
        ctx.quadraticCurveTo(280, 108, 286, 134);
        ctx.fillStyle = coat.spot;
        ctx.fill();
        ctx.restore();

        // Eyes
        drawEyes(206, 306, 246, mood, coat.blush, false);

        // Iconic wide velvety snout
        ctx.save();
        fillEllipse(256, 338, 96, 62, 0, coat.snout);
        // Subtle lower rim shadow
        ctx.beginPath();
        ctx.ellipse(256, 342, 94, 58, 0, 0.15 * Math.PI, 0.85 * Math.PI);
        ctx.strokeStyle = coat.snoutShade;
        ctx.lineWidth = 5;
        ctx.stroke();

        // Two gentle angled nostrils
        fillEllipse(222, 326, 13, 8.5, 0.34, coat.nose);
        fillEllipse(290, 326, 13, 8.5, -0.34, coat.nose);

        // Smile
        ctx.beginPath();
        if (mood === "cool") {
            ctx.moveTo(232, 360);
            ctx.quadraticCurveTo(260, 366, 284, 353);
        } else {
            ctx.moveTo(230, 356);
            ctx.quadraticCurveTo(256, 378, 282, 356);
        }
        ctx.strokeStyle = coat.nose;
        ctx.lineWidth = 5.5;
        ctx.lineCap = "round";
        ctx.stroke();
        ctx.restore();
    }

    function drawCat(coat, mood) {
        // Pointed rounded cat ears
        const drawCatEar = (dir) => {
            ctx.save();
            ctx.beginPath();
            ctx.moveTo(256 + dir * 48, 154);
            ctx.quadraticCurveTo(256 + dir * 110, 88, 256 + dir * 126, 104);
            ctx.quadraticCurveTo(256 + dir * 144, 146, 256 + dir * 118, 224);
            ctx.closePath();
            ctx.fillStyle = (coat.pattern === "calico" && dir > 0) ? coat.accent2 : coat.base;
            ctx.fill();

            ctx.beginPath();
            ctx.moveTo(256 + dir * 68, 162);
            ctx.quadraticCurveTo(256 + dir * 105, 118, 256 + dir * 114, 128);
            ctx.quadraticCurveTo(256 + dir * 124, 158, 256 + dir * 106, 206);
            ctx.closePath();
            ctx.fillStyle = coat.innerEar;
            ctx.fill();
            ctx.restore();
        };
        drawCatEar(-1);
        drawCatEar(1);

        // Sleek feline head with soft cheek tufts
        const traceCatHead = () => {
            ctx.beginPath();
            ctx.moveTo(256, 140);
            ctx.bezierCurveTo(338, 140, 384, 194, 384, 266);
            ctx.bezierCurveTo(384, 336, 334, 384, 256, 384);
            ctx.bezierCurveTo(178, 384, 128, 336, 128, 266);
            ctx.bezierCurveTo(128, 194, 174, 140, 256, 140);
            ctx.closePath();
        };

        ctx.save();
        traceCatHead();
        ctx.fillStyle = coat.base;
        ctx.fill();
        ctx.clip();

        fillEllipse(256, 388, 150, 44, 0, coat.shade);

        if (coat.pattern === "tabby") {
            // Crisp forehead tabby stripes + cheek dashes
            ctx.strokeStyle = coat.accent;
            ctx.lineCap = "round";
            ctx.lineWidth = 10;
            [[256, 142, 256, 186], [230, 146, 236, 180], [282, 146, 276, 180]].forEach(([x1, y1, x2, y2]) => {
                ctx.beginPath(); ctx.moveTo(x1, y1); ctx.lineTo(x2, y2); ctx.stroke();
            });
            ctx.lineWidth = 8;
            [[126, 258, 162, 266], [130, 286, 164, 290], [386, 258, 350, 266], [382, 286, 348, 290]].forEach(([x1, y1, x2, y2]) => {
                ctx.beginPath(); ctx.moveTo(x1, y1); ctx.lineTo(x2, y2); ctx.stroke();
            });
            fillEllipse(256, 324, 62, 42, 0, coat.muzzle);
        } else if (coat.pattern === "tuxedo") {
            // Crisp snow-white tuxedo lower face
            ctx.beginPath();
            ctx.moveTo(128, 314);
            ctx.quadraticCurveTo(212, 290, 256, 270);
            ctx.quadraticCurveTo(300, 290, 384, 314);
            ctx.lineTo(384, 396);
            ctx.lineTo(128, 396);
            ctx.closePath();
            ctx.fillStyle = coat.muzzle;
            ctx.fill();
        } else if (coat.pattern === "calico") {
            fillEllipse(178, 178, 76, 58, -0.35, coat.accent);
            fillEllipse(342, 198, 66, 62, 0.3, coat.accent2);
        }
        ctx.restore();

        const isDark = coat.pattern === "tuxedo";
        drawEyes(206, 306, 252, mood, coat.blush, isDark);

        // Dainty pink triangular nose
        ctx.save();
        ctx.beginPath();
        ctx.moveTo(243, 292);
        ctx.quadraticCurveTo(256, 286, 269, 292);
        ctx.quadraticCurveTo(266, 308, 256, 311);
        ctx.quadraticCurveTo(246, 308, 243, 292);
        ctx.closePath();
        ctx.fillStyle = coat.nose;
        ctx.fill();

        // Cute cat "w" mouth
        ctx.strokeStyle = "#2b2528";
        ctx.lineWidth = 4.8;
        ctx.lineCap = "round";
        ctx.beginPath();
        ctx.moveTo(256, 310);
        ctx.lineTo(256, 323);
        ctx.stroke();
        ctx.beginPath();
        ctx.moveTo(226, 324);
        ctx.quadraticCurveTo(241, 342, 256, 323);
        ctx.quadraticCurveTo(271, 342, 286, 324);
        ctx.stroke();

        // Crisp whiskers
        ctx.strokeStyle = isDark ? "rgba(255,255,255,0.65)" : "rgba(55,48,44,0.42)";
        ctx.lineWidth = 3.2;
        [-1, 1].forEach(dir => {
            [[-10, -8], [2, 0], [14, 10]].forEach(([dy1, dy2]) => {
                ctx.beginPath();
                ctx.moveTo(256 + dir * 74, 304 + dy1);
                ctx.quadraticCurveTo(256 + dir * 116, 300 + dy1, 256 + dir * 144, 304 + dy2);
                ctx.stroke();
            });
        });
        ctx.restore();
    }

    function drawDog(coat, mood) {
        if (coat.earType === "perky") {
            // Upright Corgi / Husky ears
            [-1, 1].forEach(dir => {
                ctx.save();
                ctx.beginPath();
                ctx.moveTo(256 + dir * 46, 158);
                ctx.quadraticCurveTo(256 + dir * 108, 72, 256 + dir * 130, 96);
                ctx.quadraticCurveTo(256 + dir * 150, 148, 256 + dir * 118, 224);
                ctx.closePath();
                ctx.fillStyle = coat.ear;
                ctx.fill();

                ctx.beginPath();
                ctx.moveTo(256 + dir * 68, 166);
                ctx.quadraticCurveTo(256 + dir * 106, 108, 256 + dir * 118, 122);
                ctx.quadraticCurveTo(256 + dir * 128, 156, 256 + dir * 104, 206);
                ctx.closePath();
                ctx.fillStyle = coat.innerEar;
                ctx.fill();
                ctx.restore();
            });
        } else {
            // Soft floppy Golden / Lab ears
            [-1, 1].forEach(dir => {
                ctx.save();
                ctx.beginPath();
                ctx.moveTo(256 + dir * 102, 168);
                ctx.bezierCurveTo(256 + dir * 166, 168, 256 + dir * 180, 272, 256 + dir * 152, 326);
                ctx.bezierCurveTo(256 + dir * 134, 356, 256 + dir * 94, 336, 256 + dir * 106, 274);
                ctx.closePath();
                ctx.fillStyle = coat.ear;
                ctx.fill();
                ctx.restore();
            });
        }

        // Friendly rounded dog head
        const traceDogHead = () => {
            ctx.beginPath();
            ctx.moveTo(256, 134);
            ctx.bezierCurveTo(340, 134, 382, 188, 380, 266);
            ctx.bezierCurveTo(378, 344, 328, 390, 256, 390);
            ctx.bezierCurveTo(184, 390, 134, 344, 132, 266);
            ctx.bezierCurveTo(130, 188, 172, 134, 256, 134);
            ctx.closePath();
        };

        ctx.save();
        traceDogHead();
        ctx.fillStyle = coat.base;
        ctx.fill();
        ctx.clip();

        fillEllipse(256, 394, 148, 44, 0, coat.shade);

        if (coat.blaze) {
            // Corgi forehead white blaze + bright cheeks
            fillEllipse(256, 212, 22, 68, 0, coat.muzzle);
            fillEllipse(256, 332, 128, 72, 0, coat.muzzle);
        } else if (coat.mask) {
            // Husky crisp white heart face mask
            fillEllipse(210, 260, 56, 62, -0.15, coat.muzzle);
            fillEllipse(302, 260, 56, 62, 0.15, coat.muzzle);
            fillEllipse(256, 332, 118, 72, 0, coat.muzzle);
        } else {
            // Soft muzzle dome
            fillEllipse(256, 322, 74, 54, 0, coat.muzzle);
        }
        ctx.restore();

        // Friendly brows
        ctx.save();
        ctx.strokeStyle = coat.mask ? "#ffffff" : coat.ear;
        ctx.lineWidth = 6;
        ctx.lineCap = "round";
        ctx.beginPath();
        ctx.moveTo(190, 218); ctx.quadraticCurveTo(208, 210, 224, 216);
        ctx.moveTo(288, 216); ctx.quadraticCurveTo(304, 210, 322, 218);
        ctx.stroke();
        ctx.restore();

        drawEyes(206, 306, 250, mood, coat.blush, false);

        // Shiny rounded dog nose
        ctx.save();
        ctx.beginPath();
        ctx.moveTo(232, 294);
        ctx.bezierCurveTo(232, 280, 280, 280, 280, 294);
        ctx.bezierCurveTo(280, 310, 266, 319, 256, 319);
        ctx.bezierCurveTo(246, 319, 232, 310, 232, 294);
        ctx.closePath();
        ctx.fillStyle = coat.nose;
        ctx.fill();
        fillEllipse(248, 291, 8, 4, -0.25, "rgba(255,255,255,0.45)");

        // Happy pink tongue on happy mood
        if (mood === "happy") {
            ctx.beginPath();
            ctx.moveTo(242, 338);
            ctx.bezierCurveTo(242, 372, 270, 372, 270, 338);
            ctx.closePath();
            ctx.fillStyle = "#f4728e";
            ctx.fill();
            ctx.beginPath();
            ctx.moveTo(256, 340); ctx.lineTo(256, 358);
            ctx.strokeStyle = "#db5574";
            ctx.lineWidth = 3;
            ctx.stroke();
        }

        // Smile mouth
        ctx.strokeStyle = coat.nose;
        ctx.lineWidth = 5;
        ctx.lineCap = "round";
        ctx.beginPath();
        ctx.moveTo(256, 318); ctx.lineTo(256, 332);
        ctx.moveTo(222, 332);
        ctx.quadraticCurveTo(240, 352, 256, 332);
        ctx.quadraticCurveTo(272, 352, 290, 332);
        ctx.stroke();
        ctx.restore();
    }

    function drawFox(coat, mood) {
        // Large sleek fox ears with dark tips
        [-1, 1].forEach(dir => {
            ctx.save();
            ctx.beginPath();
            ctx.moveTo(256 + dir * 40, 162);
            ctx.quadraticCurveTo(256 + dir * 108, 66, 256 + dir * 138, 86);
            ctx.quadraticCurveTo(256 + dir * 158, 152, 256 + dir * 116, 234);
            ctx.closePath();
            ctx.fillStyle = coat.base;
            ctx.fill();

            ctx.save();
            ctx.clip();
            fillEllipse(256 + dir * 134, 96, 34, 42, dir * 0.4, coat.tip);
            ctx.restore();

            ctx.beginPath();
            ctx.moveTo(256 + dir * 64, 170);
            ctx.quadraticCurveTo(256 + dir * 108, 110, 256 + dir * 120, 124);
            ctx.quadraticCurveTo(256 + dir * 132, 164, 256 + dir * 104, 214);
            ctx.closePath();
            ctx.fillStyle = coat.innerEar;
            ctx.fill();
            ctx.restore();
        });

        // Sleek diamond-soft fox face
        ctx.save();
        ctx.beginPath();
        ctx.moveTo(256, 144);
        ctx.bezierCurveTo(334, 144, 386, 200, 392, 266);
        ctx.bezierCurveTo(396, 314, 326, 382, 256, 384);
        ctx.bezierCurveTo(186, 382, 116, 314, 120, 266);
        ctx.bezierCurveTo(126, 200, 178, 144, 256, 144);
        ctx.closePath();
        ctx.fillStyle = coat.base;
        ctx.fill();
        ctx.clip();

        // Sweeping cream cheek scallops
        ctx.beginPath();
        ctx.moveTo(116, 276);
        ctx.quadraticCurveTo(192, 272, 256, 310);
        ctx.quadraticCurveTo(320, 272, 396, 276);
        ctx.lineTo(396, 396);
        ctx.lineTo(116, 396);
        ctx.closePath();
        ctx.fillStyle = coat.cheek;
        ctx.fill();
        ctx.restore();

        drawEyes(206, 306, 254, mood, coat.blush, false);

        // Button nose & delicate fox grin
        fillEllipse(256, 308, 16, 12, 0, coat.nose);
        fillEllipse(251, 304, 5, 3, -0.2, "rgba(255,255,255,0.45)");

        ctx.save();
        ctx.strokeStyle = coat.nose;
        ctx.lineWidth = 4.6;
        ctx.lineCap = "round";
        ctx.beginPath();
        ctx.moveTo(256, 320); ctx.lineTo(256, 332);
        ctx.moveTo(232, 334);
        ctx.quadraticCurveTo(256, 352, 280, 334);
        ctx.stroke();
        ctx.restore();
    }

    function drawPanda(coat, mood) {
        // Round plush bear ears
        [-1, 1].forEach(dir => {
            fillEllipse(256 + dir * 106, 152, 46, 46, 0, coat.ear);
            fillEllipse(256 + dir * 106, 154, 22, 22, 0, "rgba(255,255,255,0.10)");
        });

        // Plump panda head
        ctx.save();
        ctx.beginPath();
        ctx.moveTo(256, 134);
        ctx.bezierCurveTo(344, 134, 388, 194, 386, 272);
        ctx.bezierCurveTo(384, 344, 332, 388, 256, 388);
        ctx.bezierCurveTo(180, 388, 128, 344, 126, 272);
        ctx.bezierCurveTo(124, 194, 168, 134, 256, 134);
        ctx.closePath();
        ctx.fillStyle = coat.base;
        ctx.fill();
        ctx.clip();
        fillEllipse(256, 392, 152, 46, 0, coat.shade);

        if (coat.redMode) {
            // Red panda cream cheeks & eyebrows
            fillEllipse(180, 314, 62, 44, 0.15, coat.cheek);
            fillEllipse(332, 314, 62, 44, -0.15, coat.cheek);
            fillEllipse(256, 326, 56, 42, 0, coat.cheek);
            fillEllipse(208, 216, 20, 11, -0.2, coat.cheek);
            fillEllipse(304, 216, 20, 11, 0.2, coat.cheek);
        } else {
            // Classic tilted dark oval panda eye patches
            fillEllipse(202, 256, 38, 46, 0.32, coat.patch);
            fillEllipse(310, 256, 38, 46, -0.32, coat.patch);
        }
        ctx.restore();

        drawEyes(204, 308, 254, mood, coat.blush, !coat.redMode);

        // Rounded nose & gentle smile
        fillEllipse(256, 304, 19, 13, 0, coat.nose);
        fillEllipse(250, 300, 5.5, 3, -0.2, "rgba(255,255,255,0.42)");

        ctx.save();
        ctx.strokeStyle = coat.nose;
        ctx.lineWidth = 4.8;
        ctx.lineCap = "round";
        ctx.beginPath();
        ctx.moveTo(256, 317); ctx.lineTo(256, 330);
        ctx.moveTo(230, 332);
        ctx.quadraticCurveTo(256, 352, 282, 332);
        ctx.stroke();
        ctx.restore();
    }

    function drawBunny(coat, mood) {
        // Tall upright left ear
        ctx.save();
        ctx.translate(206, 138);
        ctx.rotate(-0.14);
        fillEllipse(0, -34, 34, 96, 0, coat.base);
        fillEllipse(0, -30, 18, 70, 0, coat.innerEar);
        ctx.restore();

        // Playfully tilted right ear
        ctx.save();
        ctx.translate(308, 144);
        ctx.rotate(0.28);
        fillEllipse(0, -28, 34, 92, 0, coat.base);
        fillEllipse(0, -24, 18, 66, 0, coat.innerEar);
        ctx.restore();

        // Soft plump bunny head
        ctx.save();
        ctx.beginPath();
        ctx.moveTo(256, 152);
        ctx.bezierCurveTo(334, 152, 378, 206, 378, 274);
        ctx.bezierCurveTo(378, 344, 330, 388, 256, 388);
        ctx.bezierCurveTo(182, 388, 134, 344, 134, 274);
        ctx.bezierCurveTo(134, 206, 178, 152, 256, 152);
        ctx.closePath();
        ctx.fillStyle = coat.base;
        ctx.fill();
        ctx.clip();
        fillEllipse(256, 392, 146, 44, 0, coat.shade);
        fillEllipse(256, 326, 76, 48, 0, coat.cheek);
        ctx.restore();

        drawEyes(206, 306, 260, mood, coat.blush, false);

        // Sweet pink bunny nose + Y mouth + fine whiskers
        fillEllipse(256, 304, 13, 9.5, 0, coat.nose);
        ctx.save();
        ctx.strokeStyle = "#3f3238";
        ctx.lineWidth = 4.4;
        ctx.lineCap = "round";
        ctx.beginPath();
        ctx.moveTo(256, 314); ctx.lineTo(256, 326);
        ctx.moveTo(234, 330);
        ctx.quadraticCurveTo(246, 344, 256, 326);
        ctx.quadraticCurveTo(266, 344, 278, 330);
        ctx.stroke();

        ctx.strokeStyle = "rgba(82,68,74,0.34)";
        ctx.lineWidth = 3;
        [-1, 1].forEach(dir => {
            [[-4, -8], [8, 8]].forEach(([dy1, dy2]) => {
                ctx.beginPath();
                ctx.moveTo(256 + dir * 70, 312 + dy1);
                ctx.lineTo(256 + dir * 124, 312 + dy2);
                ctx.stroke();
            });
        });
        ctx.restore();
    }

    function drawAccessory(acc, species) {
        if (!acc || acc === "none") return;
        const eyeY = species === "bunny" ? 260 : (species === "cow" ? 246 : 252);

        if (acc === "glasses") {
            ctx.save();
            ctx.strokeStyle = "#3b2f2f";
            ctx.lineWidth = 6.5;
            // Left & right translucent lenses
            [205, 307].forEach(cx => {
                ctx.beginPath();
                ctx.arc(cx, eyeY, 34, 0, Math.PI * 2);
                ctx.fillStyle = "rgba(255,255,255,0.18)";
                ctx.fill();
                ctx.stroke();

                ctx.beginPath();
                ctx.moveTo(cx - 16, eyeY - 12);
                ctx.lineTo(cx - 4, eyeY - 22);
                ctx.strokeStyle = "rgba(255,255,255,0.65)";
                ctx.lineWidth = 3.5;
                ctx.lineCap = "round";
                ctx.stroke();
                ctx.strokeStyle = "#3b2f2f";
                ctx.lineWidth = 6.5;
            });
            // Bridge + temple arms
            ctx.beginPath();
            ctx.moveTo(239, eyeY - 2);
            ctx.quadraticCurveTo(256, eyeY - 10, 273, eyeY - 2);
            ctx.moveTo(171, eyeY - 4); ctx.lineTo(138, eyeY - 10);
            ctx.moveTo(341, eyeY - 4); ctx.lineTo(374, eyeY - 10);
            ctx.stroke();
            ctx.restore();
        } else if (acc === "shades") {
            ctx.save();
            const drawLens = (x) => {
                traceRoundRect(x, eyeY - 24, 78, 52, [14, 14, 24, 24]);
                ctx.fillStyle = "#111318";
                ctx.fill();
                ctx.strokeStyle = "#3f3f46";
                ctx.lineWidth = 4;
                ctx.stroke();
                // Sleek lens glare
                ctx.beginPath();
                ctx.moveTo(x + 14, eyeY - 14);
                ctx.lineTo(x + 30, eyeY - 14);
                ctx.lineTo(x + 16, eyeY + 12);
                ctx.lineTo(x + 6, eyeY + 12);
                ctx.closePath();
                ctx.fillStyle = "rgba(255,255,255,0.22)";
                ctx.fill();
            };
            drawLens(164);
            drawLens(270);
            ctx.strokeStyle = "#18181b";
            ctx.lineWidth = 7;
            ctx.beginPath();
            ctx.moveTo(240, eyeY - 10); ctx.lineTo(272, eyeY - 10);
            ctx.moveTo(164, eyeY - 10); ctx.lineTo(136, eyeY - 14);
            ctx.moveTo(348, eyeY - 10); ctx.lineTo(376, eyeY - 14);
            ctx.stroke();
            ctx.restore();
        } else if (acc === "stethoscope") {
            ctx.save();
            // DepEd Clinic acoustic tubing draped around collar
            ctx.beginPath();
            ctx.moveTo(188, 398);
            ctx.bezierCurveTo(176, 446, 206, 476, 256, 478);
            ctx.bezierCurveTo(306, 476, 336, 446, 324, 398);
            ctx.strokeStyle = "#0ea5e9";
            ctx.lineWidth = 11;
            ctx.lineCap = "round";
            ctx.stroke();

            // Left silver binaural tube + dark ear tip
            ctx.beginPath();
            ctx.moveTo(188, 398);
            ctx.lineTo(182, 434);
            ctx.strokeStyle = "#e2e8f0";
            ctx.lineWidth = 6;
            ctx.stroke();
            fillEllipse(181, 438, 7, 7, 0, "#0f172a");

            // Right brushed-chrome chestpiece diaphragm
            ctx.beginPath();
            ctx.arc(324, 442, 20, 0, Math.PI * 2);
            ctx.fillStyle = "#e2e8f0";
            ctx.fill();
            ctx.strokeStyle = "#475569";
            ctx.lineWidth = 4;
            ctx.stroke();
            ctx.beginPath();
            ctx.arc(324, 442, 10, 0, Math.PI * 2);
            ctx.fillStyle = "#38bdf8";
            ctx.fill();
            ctx.restore();
        } else if (acc === "crown") {
            ctx.save();
            const crownY = species === "bunny" ? 148 : 134;
            ctx.translate(256, crownY);
            ctx.rotate(-0.06);
            ctx.beginPath();
            ctx.moveTo(-48, 12);
            ctx.lineTo(-56, -34);
            ctx.lineTo(-20, -10);
            ctx.lineTo(0, -44);
            ctx.lineTo(20, -10);
            ctx.lineTo(56, -34);
            ctx.lineTo(48, 12);
            ctx.closePath();
            const cGrad = ctx.createLinearGradient(0, -44, 0, 14);
            cGrad.addColorStop(0, "#fde047");
            cGrad.addColorStop(1, "#d97706");
            ctx.fillStyle = cGrad;
            ctx.fill();
            ctx.strokeStyle = "#b45309";
            ctx.lineWidth = 3.5;
            ctx.lineJoin = "round";
            ctx.stroke();

            // Subtle DepEd jewel dot + tips
            fillEllipse(0, -4, 7, 7, 0, "#2563eb");
            fillEllipse(-56, -36, 5.5, 5.5, 0, "#fef08a");
            fillEllipse(0, -46, 6.5, 6.5, 0, "#fef08a");
            fillEllipse(56, -36, 5.5, 5.5, 0, "#fef08a");
            ctx.restore();
        } else if (acc === "bowtie") {
            ctx.save();
            const y = 414;
            ctx.fillStyle = "#1d4ed8";
            ctx.strokeStyle = "#1e3a8a";
            ctx.lineWidth = 3;
            // Left & right wings
            ctx.beginPath();
            ctx.moveTo(256, y);
            ctx.lineTo(208, y - 22);
            ctx.quadraticCurveTo(198, y, 208, y + 22);
            ctx.closePath();
            ctx.fill(); ctx.stroke();

            ctx.beginPath();
            ctx.moveTo(256, y);
            ctx.lineTo(304, y - 22);
            ctx.quadraticCurveTo(314, y, 304, y + 22);
            ctx.closePath();
            ctx.fill(); ctx.stroke();

            // Center gold knot
            traceRoundRect(243, y - 13, 26, 26, 8);
            ctx.fillStyle = "#f5b400";
            ctx.fill();
            ctx.strokeStyle = "#b45309";
            ctx.stroke();
            ctx.restore();
        }
    }

    function drawAnimal() {
        ctx.save();
        ctx.filter = "none";
        const bgSpec = BACKDROPS[state.bg] || BACKDROPS.sky;
        const sp = SPECIES[state.species] || SPECIES.cow;
        const coat = sp.coats[state.coat] || sp.coats[0];

        drawStudioBackdrop(bgSpec);
        drawTorso(bgSpec, coat.shade || coat.base);

        if (state.species === "cow") drawCow(coat, state.mood);
        else if (state.species === "cat") drawCat(coat, state.mood);
        else if (state.species === "dog") drawDog(coat, state.mood);
        else if (state.species === "fox") drawFox(coat, state.mood);
        else if (state.species === "panda") drawPanda(coat, state.mood);
        else if (state.species === "bunny") drawBunny(coat, state.mood);

        drawAccessory(state.acc, state.species);
        ctx.restore();
    }

    function syncUI() {
        modeTabs.forEach(tab => {
            const on = tab.getAttribute("data-avs-tab") === state.mode;
            tab.classList.toggle("is-active", on);
            tab.setAttribute("aria-selected", on ? "true" : "false");
        });
        panels.forEach(panel => {
            panel.hidden = panel.getAttribute("data-avs-panel") !== state.mode;
        });

        const isPhoto = state.mode === "photo";
        if (stageFrame) {
            stageFrame.classList.toggle("is-draggable", isPhoto && !!state.img);
            stageFrame.classList.toggle("is-dragging", isPhoto && state.dragging);
        }
        if (emptyOverlay) {
            emptyOverlay.hidden = !(isPhoto && !state.img);
        }
        if (shuffleBtn) {
            shuffleBtn.hidden = isPhoto;
        }
        if (zoomInput) zoomInput.value = String(state.zoom);
        if (zoomValEl) zoomValEl.textContent = `${state.zoom.toFixed(2)}×`;
        if (flipBtn) flipBtn.setAttribute("aria-pressed", state.flipX ? "true" : "false");

        filterBtns.forEach(btn => {
            const on = btn.getAttribute("data-avs-filter") === state.filter;
            btn.classList.toggle("is-selected", on);
            btn.setAttribute("aria-checked", on ? "true" : "false");
        });
        if (filterLabelEl) {
            filterLabelEl.textContent = (FILTERS[state.filter] || FILTERS.original).label;
        }

        const sp = SPECIES[state.species] || SPECIES.cow;
        const coat = sp.coats[state.coat] || sp.coats[0];
        const bgSpec = BACKDROPS[state.bg] || BACKDROPS.sky;

        if (animalPanel) animalPanel.setAttribute("data-species-ctx", state.species);
        if (speciesLabelEl) speciesLabelEl.textContent = sp.label;
        if (coatLabelEl) coatLabelEl.textContent = coat.name;
        if (bgLabelEl) bgLabelEl.textContent = bgSpec.label;

        speciesBtns.forEach(btn => {
            const on = btn.getAttribute("data-avs-species") === state.species;
            btn.classList.toggle("is-selected", on);
            btn.setAttribute("aria-checked", on ? "true" : "false");
        });
        coatBtns.forEach(btn => {
            const idx = Number(btn.getAttribute("data-avs-coat"));
            const on = idx === state.coat;
            btn.classList.toggle("is-selected", on);
            btn.setAttribute("aria-checked", on ? "true" : "false");
            if (sp.coats[idx]) {
                btn.title = sp.coats[idx].name;
                btn.setAttribute("aria-label", `${sp.coats[idx].name} coat`);
            }
        });
        bgBtns.forEach(btn => {
            const on = btn.getAttribute("data-avs-bg") === state.bg;
            btn.classList.toggle("is-selected", on);
            btn.setAttribute("aria-checked", on ? "true" : "false");
        });
        moodBtns.forEach(btn => {
            const on = btn.getAttribute("data-avs-mood") === state.mood;
            btn.classList.toggle("is-selected", on);
            btn.setAttribute("aria-checked", on ? "true" : "false");
        });
        accBtns.forEach(btn => {
            const on = btn.getAttribute("data-avs-acc") === state.acc;
            btn.classList.toggle("is-selected", on);
            btn.setAttribute("aria-checked", on ? "true" : "false");
        });

        if (captionEl) {
            if (isPhoto) {
                captionEl.textContent = state.img
                    ? `Drag to reposition · ${state.zoom.toFixed(1)}× · ${(FILTERS[state.filter] || FILTERS.original).label}`
                    : "Choose a photo to crop and filter";
            } else {
                captionEl.textContent = `${sp.label} · ${coat.name}`;
            }
        }
        if (saveBtn) {
            saveBtn.disabled = state.saving || (isPhoto && !state.img);
            saveBtn.textContent = state.saving ? "Saving…" : "Save avatar";
        }
    }

    function render() {
        syncUI();
        if (state.mode === "photo") {
            drawPhoto();
        } else {
            drawAnimal();
        }
    }

    function resetPhotoTransform() {
        state.zoom = 1;
        state.offsetX = 0;
        state.offsetY = 0;
        state.rot = 0;
        state.flipX = false;
        state.filter = "original";
    }

    function loadImageUrl(url, isBlob) {
        const img = new Image();
        img.onload = () => {
            if (!isBlob && state.blobUrl) {
                URL.revokeObjectURL(state.blobUrl);
                state.blobUrl = "";
            }
            state.img = img;
            resetPhotoTransform();
            setStatus("", false);
            render();
        };
        img.onerror = () => {
            setStatus("That image could not be opened. Choose a JPG, PNG, or WebP photo.", true);
            render();
        };
        img.src = url;
    }

    function openStudio(initialMode, openerBtn) {
        state.lastFocus = openerBtn || document.activeElement;
        state.mode = initialMode === "animal" ? "animal" : "photo";
        setStatus("", false);
        modal.hidden = false;
        document.body.classList.add("qj-open");

        if (state.mode === "photo" && !state.img && currentAvatarUrl) {
            loadImageUrl(currentAvatarUrl, false);
        } else {
            render();
        }
        const activeTab = modal.querySelector(`.avs-mode-tab[data-avs-tab="${state.mode}"]`);
        activeTab?.focus();
    }

    function closeStudio() {
        if (modal.hidden || state.saving) return;
        modal.hidden = true;
        document.body.classList.remove("qj-open");
        setStatus("", false);
        state.lastFocus?.focus?.();
    }

    // Openers
    document.querySelectorAll("[data-avatar-studio-open]").forEach(btn => {
        btn.addEventListener("click", () => {
            const targetMode = btn.getAttribute("data-avatar-studio-open") || "photo";
            openStudio(targetMode, btn);
        });
    });

    // Mode tabs
    modeTabs.forEach(tab => {
        tab.addEventListener("click", () => {
            const next = tab.getAttribute("data-avs-tab") === "animal" ? "animal" : "photo";
            state.mode = next;
            setStatus("", false);
            if (next === "photo" && !state.img && currentAvatarUrl) {
                loadImageUrl(currentAvatarUrl, false);
            } else {
                render();
            }
        });
    });

    // File selection
    fileInput?.addEventListener("change", () => {
        const file = fileInput.files && fileInput.files[0];
        if (!file) return;
        if (file.size > MAX_BYTES) {
            setStatus("Photo exceeds the 10 MB limit. Choose a smaller image.", true);
            fileInput.value = "";
            return;
        }
        if (state.blobUrl) URL.revokeObjectURL(state.blobUrl);
        state.blobUrl = URL.createObjectURL(file);
        if (pickLabel) pickLabel.textContent = "Change photo";
        loadImageUrl(state.blobUrl, true);
    });

    loadCurrentBtn?.addEventListener("click", () => {
        if (!currentAvatarUrl) return;
        if (fileInput) fileInput.value = "";
        loadImageUrl(currentAvatarUrl, false);
    });

    // Photo framing & filter listeners
    zoomInput?.addEventListener("input", () => {
        state.zoom = Math.max(1, Math.min(3, parseFloat(zoomInput.value) || 1));
        render();
    });

    rotateBtn?.addEventListener("click", () => {
        if (!state.img) return;
        state.rot = (state.rot + 90) % 360;
        render();
    });

    flipBtn?.addEventListener("click", () => {
        if (!state.img) return;
        state.flipX = !state.flipX;
        render();
    });

    resetBtn?.addEventListener("click", () => {
        if (!state.img) return;
        resetPhotoTransform();
        render();
    });

    filterBtns.forEach(btn => {
        btn.addEventListener("click", () => {
            const f = btn.getAttribute("data-avs-filter") || "original";
            if (!FILTERS[f]) return;
            state.filter = f;
            render();
        });
    });

    // Pointer drag & wheel zoom on canvas stage (Photo mode)
    canvas.addEventListener("pointerdown", ev => {
        if (state.mode !== "photo" || !state.img) return;
        ev.preventDefault();
        state.dragging = true;
        state.dragStartX = ev.clientX;
        state.dragStartY = ev.clientY;
        state.dragOriginX = state.offsetX;
        state.dragOriginY = state.offsetY;
        try { canvas.setPointerCapture(ev.pointerId); } catch {}
        stageFrame?.classList.add("is-dragging");
    });

    canvas.addEventListener("pointermove", ev => {
        if (!state.dragging || state.mode !== "photo" || !state.img) return;
        const rect = canvas.getBoundingClientRect();
        const scale = rect.width > 0 ? (SIZE / rect.width) : 2;
        state.offsetX = state.dragOriginX + (ev.clientX - state.dragStartX) * scale;
        state.offsetY = state.dragOriginY + (ev.clientY - state.dragStartY) * scale;
        drawPhoto();
    });

    const endDrag = ev => {
        if (!state.dragging) return;
        state.dragging = false;
        try { canvas.releasePointerCapture(ev.pointerId); } catch {}
        stageFrame?.classList.remove("is-dragging");
    };
    canvas.addEventListener("pointerup", endDrag);
    canvas.addEventListener("pointercancel", endDrag);

    canvas.addEventListener("wheel", ev => {
        if (state.mode !== "photo" || !state.img) return;
        ev.preventDefault();
        const delta = ev.deltaY < 0 ? 0.1 : -0.1;
        state.zoom = Math.max(1, Math.min(3, Math.round((state.zoom + delta) * 50) / 50));
        render();
    }, { passive: false });

    // Animal customizer listeners
    speciesBtns.forEach(btn => {
        btn.addEventListener("click", () => {
            const sp = btn.getAttribute("data-avs-species") || "cow";
            if (!SPECIES[sp]) return;
            state.species = sp;
            state.coat = 0;
            render();
        });
    });

    coatBtns.forEach(btn => {
        btn.addEventListener("click", () => {
            state.coat = Math.max(0, Math.min(3, Number(btn.getAttribute("data-avs-coat")) || 0));
            render();
        });
    });

    bgBtns.forEach(btn => {
        btn.addEventListener("click", () => {
            const bg = btn.getAttribute("data-avs-bg") || "sky";
            if (!BACKDROPS[bg]) return;
            state.bg = bg;
            render();
        });
    });

    moodBtns.forEach(btn => {
        btn.addEventListener("click", () => {
            state.mood = btn.getAttribute("data-avs-mood") || "happy";
            render();
        });
    });

    accBtns.forEach(btn => {
        btn.addEventListener("click", () => {
            state.acc = btn.getAttribute("data-avs-acc") || "none";
            render();
        });
    });

    shuffleBtn?.addEventListener("click", () => {
        const spKeys = Object.keys(SPECIES);
        const bgKeys = Object.keys(BACKDROPS);
        const moods = ["happy", "wink", "cool", "cozy"];
        const accs = ["none", "glasses", "shades", "stethoscope", "crown", "bowtie"];
        state.species = spKeys[Math.floor(Math.random() * spKeys.length)];
        state.coat = Math.floor(Math.random() * 4);
        state.bg = bgKeys[Math.floor(Math.random() * bgKeys.length)];
        state.mood = moods[Math.floor(Math.random() * moods.length)];
        state.acc = accs[Math.floor(Math.random() * accs.length)];
        render();
    });

    // Save rendered 512x512 canvas via existing upload_avatar endpoint
    saveBtn?.addEventListener("click", () => {
        if (state.saving) return;
        if (state.mode === "photo" && !state.img) {
            setStatus("Choose a photo first, or switch to Animal Avatars.", true);
            return;
        }
        render();
        state.saving = true;
        setStatus("Saving avatar…", false);
        syncUI();

        canvas.toBlob(async blob => {
            if (!blob) {
                state.saving = false;
                setStatus("Could not prepare avatar image. Please try again.", true);
                syncUI();
                return;
            }
            try {
                const fd = new FormData();
                const csrfInput = form?.querySelector('input[name="csrf_token"]');
                if (csrfInput) fd.append("csrf_token", csrfInput.value);
                fd.append("action", "upload_avatar");
                fd.append("response_mode", "json");
                fd.append("avatar_file", blob, state.mode === "animal" ? `deped-${state.species}-avatar.png` : "deped-profile-avatar.png");

                const res = await fetch(window.location.href, {
                    method: "POST",
                    body: fd,
                    credentials: "same-origin",
                    headers: { "X-Requested-With": "XMLHttpRequest" },
                });
                let data = null;
                try { data = await res.json(); } catch {}
                if (!res.ok || !data || !data.ok) {
                    throw new Error((data && data.message) || "Could not save your profile picture right now.");
                }
                setStatus("Saved! Updating your profile…", false);
                window.location.assign(window.location.href);
            } catch (err) {
                state.saving = false;
                setStatus(err && err.message ? err.message : "Could not save your profile picture right now.", true);
                syncUI();
            }
        }, "image/png");
    });

    closeBtns.forEach(btn => btn.addEventListener("click", closeStudio));
    modal.addEventListener("click", ev => {
        if (ev.target === modal) closeStudio();
    });
    document.addEventListener("keydown", ev => {
        if (ev.key === "Escape" && !modal.hidden) {
            ev.preventDefault();
            closeStudio();
        }
    });
})();

// --- 16B. Account & Security Live Password Strength, Rules & Match Indicator ([data-sec-pw-form]) ---
document.querySelectorAll("[data-sec-pw-form]").forEach(form => {
    const newInput = form.querySelector("[data-sec-new-pw]");
    const confirmInput = form.querySelector("[data-sec-confirm-pw]");
    const meter = form.querySelector("[data-sec-strength]");
    const strengthLabel = form.querySelector("[data-sec-strength-label]");
    const matchHint = form.querySelector("[data-sec-match-hint]");
    const ruleLen = form.querySelector('[data-sec-rule="len"]');
    const ruleUpper = form.querySelector('[data-sec-rule="upper"]');
    const ruleNum = form.querySelector('[data-sec-rule="num"]');
    if (!newInput) return;

    const labels = ["", "Weak", "Fair", "Good", "Strong"];

    const updateStrength = () => {
        const val = newInput.value || "";
        const hasLen = val.length >= 8;
        const hasUpper = /[A-Z]/.test(val);
        const hasNum = /[0-9]/.test(val);
        const hasBonus = val.length >= 12 || /[^A-Za-z0-9]/.test(val);

        if (ruleLen) ruleLen.classList.toggle("is-met", hasLen);
        if (ruleUpper) ruleUpper.classList.toggle("is-met", hasUpper);
        if (ruleNum) ruleNum.classList.toggle("is-met", hasNum);

        let score = 0;
        if (val.length > 0) {
            const met = (hasLen ? 1 : 0) + (hasUpper ? 1 : 0) + (hasNum ? 1 : 0);
            score = met === 3 ? (hasBonus ? 4 : 3) : Math.max(1, met);
        }
        if (meter) meter.setAttribute("data-sec-strength", String(score));
        if (strengthLabel) {
            strengthLabel.textContent = labels[score] || "";
            strengthLabel.className = "sec-strength-label" + (score > 0 ? (" is-s" + score) : "");
        }
        updateMatch();
    };

    const updateMatch = () => {
        if (!confirmInput || !matchHint) return;
        const v1 = newInput.value || "";
        const v2 = confirmInput.value || "";
        if (!v2) {
            matchHint.hidden = true;
            matchHint.textContent = "";
            matchHint.className = "sec-match-hint";
            return;
        }
        const same = v1 === v2;
        matchHint.hidden = false;
        matchHint.textContent = same ? "Passwords match" : "Passwords do not match";
        matchHint.className = "sec-match-hint " + (same ? "is-match" : "is-mismatch");
    };

    newInput.addEventListener("input", updateStrength);
    if (confirmInput) {
        confirmInput.addEventListener("input", updateMatch);
    }
});

// --- 16C. ICT Cryptographic Temporary Password Regenerator ([data-gen-temp-pw]) ---
document.querySelectorAll("[data-gen-temp-pw]").forEach(btn => {
    btn.addEventListener("click", () => {
        const targetId = btn.getAttribute("data-gen-temp-pw");
        const input = targetId ? document.getElementById(targetId) : null;
        if (!input || !window.crypto || !window.crypto.getRandomValues) return;
        const upper = "ABCDEFGHJKLMNPQRSTUVWXYZ";
        const lower = "abcdefghijkmnopqrstuvwxyz";
        const digits = "23456789";
        const pool = upper + lower + digits;
        const randInt = max => {
            const buf = new Uint32Array(1);
            window.crypto.getRandomValues(buf);
            return buf[0] % max;
        };
        const pick = s => s[randInt(s.length)];
        const arr = [pick(upper), pick(upper), pick(lower), pick(lower), pick(digits), pick(digits), pick(pool), pick(pool)];
        for (let i = arr.length - 1; i > 0; i--) {
            const j = randInt(i + 1);
            [arr[i], arr[j]] = [arr[j], arr[i]];
        }
        input.value = "Dep-" + arr.slice(0, 4).join("") + "-" + arr.slice(4, 8).join("");
        input.focus();
        input.select();
    });
});

// --- 17. Past Medical History Timeline Filter & Print Trigger ([data-pmh-timeline-scope]) ---
document.querySelectorAll("[data-pmh-timeline-scope]").forEach(scope => {
    const buttons = Array.from(scope.querySelectorAll("[data-pmh-filter]"));
    const items = Array.from(scope.querySelectorAll("[data-pmh-type]"));
    const emptyMsg = scope.querySelector("[data-pmh-empty]");
    if (!buttons.length || !items.length) return;

    buttons.forEach(btn => {
        btn.addEventListener("click", () => {
            const filter = btn.getAttribute("data-pmh-filter") || "all";
            buttons.forEach(b => b.classList.toggle("is-active", b === btn));
            let visible = 0;
            items.forEach(item => {
                const match = filter === "all" || item.getAttribute("data-pmh-type") === filter;
                item.hidden = !match;
                if (match) visible++;
            });
            if (emptyMsg) emptyMsg.hidden = visible > 0;
        });
    });
});

document.querySelectorAll("[data-print-page]").forEach(btn => {
    btn.addEventListener("click", () => window.print());
});

// --- 18. Real-Time ALL CAPS Input Enforcer ([data-force-uppercase]) ---
// Immediately converts typed or pasted names & employee details to uppercase even when Caps Lock is off,
// while preserving caret position and handling dead-key/IME composition (e.g. ñ -> Ñ).
document.querySelectorAll("[data-force-uppercase]").forEach(input => {
    const enforceCaps = () => {
        const current = input.value;
        const upper = current.toUpperCase();
        if (current === upper) return;
        const start = input.selectionStart;
        const end = input.selectionEnd;
        input.value = upper;
        if (typeof start === "number" && typeof end === "number" && typeof input.setSelectionRange === "function") {
            try {
                input.setSelectionRange(start, end);
            } catch {
                // Ignore selection restore on input types that disallow selectionRange
            }
        }
    };
    input.addEventListener("input", event => {
        if (event.isComposing) return;
        enforceCaps();
    });
    input.addEventListener("compositionend", enforceCaps);
    input.addEventListener("change", enforceCaps);
    if (input.value) enforceCaps();
});

// --- 19. Auto-Strip Redundant @deped.gov.ph Suffix on Split Email Input ([data-email-local-input]) ---
// If a user types or pastes "justinetadifa@deped.gov.ph" beside the "@deped.gov.ph" badge,
// strip the redundant domain suffix immediately so it never doubles. When an alternate full email
// (such as a local demo test address) is entered or autofilled, smoothly collapse the suffix badge.
document.querySelectorAll("[data-email-local-input]").forEach(input => {
    const domain = (input.getAttribute("data-email-domain") || "deped.gov.ph").trim();
    const escaped = domain.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
    const suffixRe = new RegExp("(?:\\s*@" + escaped + ")+$", "i");
    const box = input.closest(".ios-input-box");

    const syncDomainBadge = () => {
        if (!box) return;
        const val = input.value.trim();
        const atIdx = val.indexOf("@");
        const hasOtherDomain = atIdx > 0 && atIdx < val.length - 1;
        box.classList.toggle("has-full-email", hasOtherDomain);
    };

    const stripSuffix = (trimTrailingAt = false) => {
        const before = input.value;
        let next = before.replace(suffixRe, "");
        if (trimTrailingAt) {
            next = next.trim().replace(/@+$/, "");
        }
        if (next !== before) {
            input.value = next;
        }
        syncDomainBadge();
    };

    input.addEventListener("input", () => stripSuffix(false));
    input.addEventListener("change", () => stripSuffix(true));
    input.addEventListener("blur", () => stripSuffix(true));
    input.addEventListener("animationstart", event => {
        if (event.animationName === "iosAutofillDetect") {
            stripSuffix(false);
        }
    });
    if (input.form) {
        input.form.addEventListener("submit", () => stripSuffix(true));
    }
    stripSuffix(true);
    window.setTimeout(syncDomainBadge, 260);
});

// --- 20. Post-Login Celebration -> RA 10173 Privacy Consent -> Cinematic Welcome Rack-Focus Reveal ---
const welcomeSuccess = document.querySelector("[data-welcome-success]");
const welcomeStage = document.querySelector("[data-welcome-stage]");
if (welcomeSuccess && welcomeStage) {
    const loginCard = welcomeSuccess.querySelector("[data-ws-login-card]");
    const privacyCard = welcomeSuccess.querySelector("[data-privacy-consent]");
    const doneBtns = Array.from(welcomeSuccess.querySelectorAll("[data-welcome-success-done]"));
    let stage = "login"; // "login" | "privacy" | "done"
    let afterConsentHref = "";

    const revealWelcomeStage = () => {
        if (stage === "done") return;
        stage = "done";
        welcomeSuccess.classList.add("is-dismissing");
        // Begin rack-focus unblur & staggered cinema reveal immediately as the frosted overlay lifts
        window.requestAnimationFrame(() => {
            welcomeStage.classList.remove("is-blurred-behind");
            welcomeStage.classList.add("is-revealed");
        });
        window.setTimeout(() => {
            welcomeSuccess.hidden = true;
        }, 440);
    };

    const advanceFromLoginCard = (redirectHref = "") => {
        if (stage !== "login") return;
        if (privacyCard) {
            stage = "privacy";
            afterConsentHref = redirectHref || "";
            if (loginCard) loginCard.classList.add("is-exiting");
            window.setTimeout(() => {
                if (loginCard) loginCard.hidden = true;
                privacyCard.hidden = false;
                welcomeSuccess.setAttribute("aria-labelledby", "privacy-consent-title");
                window.requestAnimationFrame(() => {
                    privacyCard.classList.add("is-entering");
                });
            }, 260);
            return;
        }
        if (redirectHref) {
            window.location.href = redirectHref;
            return;
        }
        revealWelcomeStage();
    };

    doneBtns.forEach(btn => {
        btn.addEventListener("click", () => {
            advanceFromLoginCard(btn.getAttribute("data-after-consent-href") || "");
        });
    });

    if (privacyCard) {
        const noticeToggle = privacyCard.querySelector("[data-pc-notice-toggle]");
        const noticeDrawer = privacyCard.querySelector("[data-pc-notice-drawer]");
        const pcForm = privacyCard.querySelector("[data-pc-form]");
        const pcCheckbox = privacyCard.querySelector("[data-pc-checkbox]");
        const pcSubmit = privacyCard.querySelector("[data-pc-submit]");
        const pcSubmitLbl = privacyCard.querySelector("[data-pc-submit-label]");
        const pcError = privacyCard.querySelector("[data-pc-error]");

        if (noticeToggle && noticeDrawer) {
            noticeToggle.addEventListener("click", () => {
                const open = noticeDrawer.classList.toggle("is-open");
                noticeToggle.setAttribute("aria-expanded", open ? "true" : "false");
            });
        }

        const syncAgreeState = () => {
            if (!pcCheckbox || !pcSubmit) return;
            pcSubmit.disabled = !pcCheckbox.checked;
            if (pcCheckbox.checked && pcError) {
                pcError.hidden = true;
                pcError.textContent = "";
            }
        };
        if (pcCheckbox) {
            pcCheckbox.addEventListener("change", syncAgreeState);
            syncAgreeState();
        }

        if (pcForm && pcCheckbox && pcSubmit) {
            pcForm.addEventListener("submit", async event => {
                event.preventDefault();
                if (!pcCheckbox.checked) {
                    if (pcError) {
                        pcError.textContent = "Please check the consent box to proceed.";
                        pcError.hidden = false;
                    }
                    return;
                }
                pcSubmit.disabled = true;
                if (pcSubmitLbl) pcSubmitLbl.textContent = "Saving…";
                if (pcError) pcError.hidden = true;

                try {
                    const body = new FormData(pcForm);
                    body.set("response_mode", "json");
                    const resp = await fetch(window.location.href, {
                        method: "POST",
                        body,
                        credentials: "same-origin",
                        headers: { "X-Requested-With": "XMLHttpRequest" },
                    });
                    const data = await resp.json().catch(() => ({}));
                    if (!resp.ok || !data.ok) {
                        throw new Error(data.message || "Could not record consent right now. Please try again.");
                    }
                    if (afterConsentHref) {
                        welcomeSuccess.classList.add("is-dismissing");
                        window.setTimeout(() => {
                            window.location.href = afterConsentHref;
                        }, 240);
                        return;
                    }
                    revealWelcomeStage();
                } catch (err) {
                    pcSubmit.disabled = false;
                    if (pcSubmitLbl) pcSubmitLbl.textContent = "Agree & continue";
                    if (pcError) {
                        pcError.textContent = err instanceof Error ? err.message : "Could not record consent right now.";
                        pcError.hidden = false;
                    }
                }
            });
        }
    }

    document.addEventListener("keydown", event => {
        if (stage !== "login") return;
        if (event.key === "Escape") {
            event.preventDefault();
            advanceFromLoginCard("");
        } else if (event.key === "Enter" && !(document.activeElement && document.activeElement.tagName === "A")) {
            event.preventDefault();
            advanceFromLoginCard("");
        }
    });
}

// --- 21. Interactive Topbar Dropdown Menus (Laboratory, ECG, X-Ray, Treatment, Exams) ---
const navDropdowns = Array.from(document.querySelectorAll("[data-nav-dd]"));
if (navDropdowns.length > 0) {
    const closeAllNavDropdowns = (except = null) => {
        navDropdowns.forEach(dd => {
            if (dd === except) return;
            const trig = dd.querySelector("[data-nav-dd-trigger]");
            const menu = dd.querySelector("[data-nav-dd-menu]");
            dd.classList.remove("is-open");
            if (trig) trig.setAttribute("aria-expanded", "false");
            if (menu) menu.hidden = true;
        });
    };

    navDropdowns.forEach(dd => {
        const trig = dd.querySelector("[data-nav-dd-trigger]");
        const menu = dd.querySelector("[data-nav-dd-menu]");
        if (!trig || !menu) return;

        trig.addEventListener("click", event => {
            event.preventDefault();
            event.stopPropagation();
            const opening = menu.hidden;
            closeAllNavDropdowns(opening ? dd : null);
            dd.classList.toggle("is-open", opening);
            trig.setAttribute("aria-expanded", opening ? "true" : "false");
            menu.hidden = !opening;
        });
    });

    document.addEventListener("click", event => {
        if (!event.target.closest("[data-nav-dd]")) {
            closeAllNavDropdowns();
        }
    });

    document.addEventListener("keydown", event => {
        if (event.key === "Escape") {
            const openDd = navDropdowns.find(dd => dd.classList.contains("is-open"));
            if (openDd) {
                const trig = openDd.querySelector("[data-nav-dd-trigger]");
                closeAllNavDropdowns();
                if (trig) trig.focus();
            }
        }
    });
}

// --- 22. ICT Employment Classification Toggle (PERMANENT vs NON-PLANTILLA -> COS / JO Dropdown) ---
document.querySelectorAll("[data-emp-cat-scope]").forEach(scope => {
    const opts = Array.from(scope.querySelectorAll("[data-emp-cat-opt]"));
    const nonpWrap = scope.querySelector("[data-non-plantilla-wrap]");
    const nonpSelect = scope.querySelector("[data-non-plantilla-select]");
    if (!opts.length) return;

    const syncCat = () => {
        let selected = "permanent";
        opts.forEach(opt => {
            const radio = opt.querySelector('input[type="radio"]');
            const isChecked = Boolean(radio && radio.checked);
            opt.classList.toggle("is-active", isChecked);
            if (isChecked) selected = radio.value;
        });
        const showSub = selected === "non_plantilla";
        if (nonpWrap) nonpWrap.hidden = !showSub;
        if (nonpSelect) nonpSelect.required = showSub;
    };

    opts.forEach(opt => {
        const radio = opt.querySelector('input[type="radio"]');
        if (radio) radio.addEventListener("change", syncCat);
    });
    syncCat();
});

// --- 23. Security Password Spotlight Focus ---
if (window.location.hash === "#update-password") {
    const pwCard = document.getElementById("update-password");
    if (pwCard) {
        pwCard.scrollIntoView({ behavior: "smooth", block: "center" });
        const firstPwInput = pwCard.querySelector("input[type=password]");
        if (firstPwInput) {
            window.setTimeout(() => firstPwInput.focus(), 220);
        }
    }
}

// --- 24. Mobile Fixed Bottom Dock Upward Popover Sheets (Records / More) ---
const mobileSheets = Array.from(document.querySelectorAll("[data-mobile-sheet]"));
const mobileSheetTriggers = Array.from(document.querySelectorAll("[data-mobile-sheet-open]"));
const mobileSheetBackdrop = document.querySelector("[data-mobile-sheet-backdrop]");
if (mobileSheets.length && mobileSheetTriggers.length) {
    const closeAllMobileSheets = () => {
        mobileSheets.forEach(sheet => { sheet.hidden = true; });
        mobileSheetTriggers.forEach(trig => {
            trig.setAttribute("aria-expanded", "false");
            trig.classList.remove("is-sheet-open");
        });
        if (mobileSheetBackdrop) mobileSheetBackdrop.hidden = true;
    };

    mobileSheetTriggers.forEach(trig => {
        trig.addEventListener("click", () => {
            const targetKey = trig.getAttribute("data-mobile-sheet-open");
            const sheet = mobileSheets.find(s => s.getAttribute("data-mobile-sheet") === targetKey);
            if (!sheet) return;
            const opening = sheet.hidden;
            closeAllMobileSheets();
            if (opening) {
                sheet.hidden = false;
                trig.setAttribute("aria-expanded", "true");
                trig.classList.add("is-sheet-open");
                if (mobileSheetBackdrop) mobileSheetBackdrop.hidden = false;
            }
        });
    });

    document.querySelectorAll("[data-mobile-sheet-close]").forEach(btn => {
        btn.addEventListener("click", closeAllMobileSheets);
    });
    if (mobileSheetBackdrop) {
        mobileSheetBackdrop.addEventListener("click", closeAllMobileSheets);
    }
    document.addEventListener("keydown", event => {
        if (event.key === "Escape") closeAllMobileSheets();
    });
}

// --- 25. Consultation Request Form & Clinic Assessment / Diagnosis Controls ---
// Progressive enhancement: all rules are also strictly enforced server-side.
(function initConsultUpgrades() {
    function clearFieldsInside(container) {
        if (!container) return;
        container.querySelectorAll("input, select, textarea").forEach(el => {
            if (el.type === "checkbox" || el.type === "radio") {
                if (el.checked) {
                    el.checked = false;
                    const pill = el.closest(".creq-pill-opt, .creq-result-opt");
                    if (pill) pill.classList.remove("is-selected");
                    el.dispatchEvent(new Event("change", { bubbles: true }));
                }
            } else if (el.hasAttribute("data-clear-when-hidden") || el.tagName === "SELECT") {
                el.value = "";
            }
        });
    }

    function syncPillGroup(radio) {
        if (!radio || !radio.name) return;
        const scope = radio.closest(".creq-pill-row") || radio.form || document;
        scope.querySelectorAll(`input[type="radio"][name="${CSS.escape(radio.name)}"]`).forEach(r => {
            const lbl = r.closest(".creq-pill-opt");
            if (lbl) lbl.classList.toggle("is-selected", r.checked);
        });
    }

    // Global pill radio highlight sync (used on both employee form & clinic diagnosis status)
    document.querySelectorAll('.creq-pill-opt input[type="radio"]').forEach(radio => {
        radio.addEventListener("change", () => syncPillGroup(radio));
        if (radio.checked) syncPillGroup(radio);
    });

    // A. Employee Consultation Request Form ([data-consult-request-form])
    const reqForm = document.querySelector("[data-consult-request-form]");
    if (reqForm) {
        const reasonRadios = Array.from(reqForm.querySelectorAll("[data-reason-radio]"));
        const reasonPanels = Array.from(reqForm.querySelectorAll("[data-reason-panel]"));
        const reasonOtherInput = reqForm.querySelector("#reason-other-input");

        function syncReason(isUserChange) {
            const picked = reasonRadios.find(r => r.checked);
            const code = picked ? picked.value : "";
            reasonRadios.forEach(r => {
                const card = r.closest("[data-reason-card]");
                if (card) card.classList.toggle("is-selected", r.checked);
            });
            reasonPanels.forEach(panel => {
                const panelCode = panel.getAttribute("data-reason-panel") || "";
                const show = code !== "" && panelCode === code;
                const wasShown = !panel.hidden;
                panel.hidden = !show;
                if (!show && (isUserChange && wasShown)) {
                    if (panelCode === "other" || panelCode === "symptoms") {
                        clearFieldsInside(panel);
                    }
                }
            });
            if (reasonOtherInput) {
                reasonOtherInput.required = code === "other";
                if (code !== "other" && isUserChange) {
                    reasonOtherInput.value = "";
                }
            }
        }

        reasonRadios.forEach(r => r.addEventListener("change", () => syncReason(true)));
        syncReason(false);

        // Searchable Clinic-Reviewed Results Picker
        reqForm.querySelectorAll("[data-result-picker]").forEach(picker => {
            const searchInput = picker.querySelector("[data-result-search]");
            const items = Array.from(picker.querySelectorAll("[data-result-item]"));
            const emptyMsg = picker.querySelector("[data-result-empty]");

            function syncSelectedResult() {
                items.forEach(item => {
                    const radio = item.querySelector('input[type="radio"]');
                    item.classList.toggle("is-selected", Boolean(radio && radio.checked));
                });
            }

            items.forEach(item => {
                const radio = item.querySelector('input[type="radio"]');
                if (radio) radio.addEventListener("change", syncSelectedResult);
            });
            syncSelectedResult();

            if (searchInput) {
                searchInput.addEventListener("input", () => {
                    const q = searchInput.value.trim().toLowerCase();
                    let visible = 0;
                    items.forEach(item => {
                        const hay = (item.getAttribute("data-search-haystack") || "").toLowerCase();
                        const match = q === "" || hay.includes(q);
                        item.hidden = !match;
                        if (match) visible++;
                    });
                    if (emptyMsg) emptyMsg.hidden = visible > 0;
                });
            }
        });

        // Checkbox-driven conditional text inputs (Other conditions/family/allergies/beverage & Medicine/Food allergies)
        reqForm.querySelectorAll("[data-toggle-target]").forEach(box => {
            const targetId = box.getAttribute("data-toggle-target");
            const wrap = targetId ? document.getElementById(targetId) : null;
            if (!wrap) return;
            const textInputs = Array.from(wrap.querySelectorAll('input[type="text"], textarea'));

            function syncToggle(isUserChange) {
                const show = box.checked;
                wrap.hidden = !show;
                textInputs.forEach(inp => {
                    inp.required = show;
                    if (!show && isUserChange) {
                        inp.value = "";
                    }
                });
            }

            box.addEventListener("change", () => syncToggle(true));
            syncToggle(false);
        });

        // Yes/No conditional panels (Current medications, Past surgery, Hospitalization in 12 mos)
        reqForm.querySelectorAll("[data-yesno-group]").forEach(group => {
            const panelId = group.getAttribute("data-yesno-group");
            const panel = panelId ? document.getElementById(panelId) : null;
            const radios = Array.from(group.querySelectorAll("[data-yesno-radio]"));
            if (!panel || !radios.length) return;

            function syncYesNo(isUserChange) {
                const picked = radios.find(r => r.checked);
                const isYes = Boolean(picked && picked.value === "yes");
                const wasShown = !panel.hidden;
                panel.hidden = !isYes;

                const reqProc = panel.querySelector('input[name="hh_surgery_procedure"], input[name="hh_hosp_reason"]');
                if (reqProc) reqProc.required = isYes;

                if (!isYes && isUserChange && wasShown) {
                    clearFieldsInside(panel);
                    // Collapse repeatable medication rows back to one blank row when switching to No
                    const medRowsWrap = panel.querySelector("[data-med-rows]");
                    if (medRowsWrap) {
                        const rows = Array.from(medRowsWrap.querySelectorAll("[data-med-row]"));
                        rows.slice(1).forEach(r => r.remove());
                        const addBtn = panel.querySelector("[data-med-add]");
                        if (addBtn) addBtn.disabled = false;
                    }
                }
            }

            radios.forEach(r => r.addEventListener("change", () => syncYesNo(true)));
            syncYesNo(false);
        });

        // Repeatable Current Medications rows
        reqForm.querySelectorAll("[data-med-repeater]").forEach(rep => {
            const rowsWrap = rep.querySelector("[data-med-rows]");
            const tpl = rep.querySelector("[data-med-template]");
            const addBtn = rep.querySelector("[data-med-add]");
            if (!rowsWrap || !tpl || !addBtn) return;

            function syncAddBtn() {
                addBtn.disabled = rowsWrap.querySelectorAll("[data-med-row]").length >= 12;
            }

            addBtn.addEventListener("click", () => {
                if (rowsWrap.querySelectorAll("[data-med-row]").length >= 12) return;
                rowsWrap.append(tpl.content.cloneNode(true));
                const newest = rowsWrap.lastElementChild;
                const firstInput = newest ? newest.querySelector("input") : null;
                if (firstInput) firstInput.focus();
                syncAddBtn();
            });

            rowsWrap.addEventListener("click", event => {
                const btn = event.target instanceof HTMLElement ? event.target.closest("[data-med-remove]") : null;
                if (!btn) return;
                const row = btn.closest("[data-med-row]");
                if (!row) return;
                const allRows = rowsWrap.querySelectorAll("[data-med-row]");
                if (allRows.length <= 1) {
                    row.querySelectorAll("input").forEach(inp => { inp.value = ""; });
                } else {
                    row.remove();
                }
                syncAddBtn();
            });
            syncAddBtn();
        });

        // Smoking conditional fields (start age & per-day for current/former; quit age for former only)
        reqForm.querySelectorAll("[data-smoking-scope]").forEach(scope => {
            const sel = scope.querySelector("[data-smoking-select]");
            const details = scope.querySelector("[data-smoking-details]");
            const quitWrap = scope.querySelector("[data-smoking-quit]");
            if (!sel || !details) return;

            function syncSmoking(isUserChange) {
                const v = sel.value;
                const showDetails = v === "current" || v === "former";
                const showQuit = v === "former";
                details.hidden = !showDetails;
                if (quitWrap) quitWrap.hidden = !showQuit;
                if (isUserChange) {
                    if (!showDetails) {
                        clearFieldsInside(details);
                    } else if (!showQuit && quitWrap) {
                        clearFieldsInside(quitWrap);
                    }
                }
            }

            sel.addEventListener("change", () => syncSmoking(true));
            syncSmoking(false);
        });

        // Alcohol conditional fields (beverages + Other + frequency revealed only when occasional/regular)
        reqForm.querySelectorAll("[data-alcohol-scope]").forEach(scope => {
            const sel = scope.querySelector("[data-alcohol-select]");
            const details = scope.querySelector("[data-alcohol-details]");
            if (!sel || !details) return;

            function syncAlcohol(isUserChange) {
                const v = sel.value;
                const showAlc = v === "occasional" || v === "regular";
                const wasShown = !details.hidden;
                details.hidden = !showAlc;
                if (!showAlc && isUserChange && wasShown) {
                    clearFieldsInside(details);
                    const otherWrap = details.querySelector("#hh-alc-other-wrap");
                    if (otherWrap) otherWrap.hidden = true;
                }
            }

            sel.addEventListener("change", () => syncAlcohol(true));
            syncAlcohol(false);
        });

        // Screening history rows (reveal date & findings only when marked Done)
        reqForm.querySelectorAll("[data-screening-row]").forEach(row => {
            const radios = Array.from(row.querySelectorAll("[data-scr-radio]"));
            const fields = row.querySelector("[data-scr-fields]");
            if (!radios.length || !fields) return;

            function syncScreening(isUserChange) {
                const picked = radios.find(r => r.checked);
                const isDone = Boolean(picked && picked.value === "done");
                const wasShown = !fields.hidden;
                fields.hidden = !isDone;
                if (!isDone && isUserChange && wasShown) {
                    clearFieldsInside(fields);
                }
            }

            radios.forEach(r => r.addEventListener("change", () => syncScreening(true)));
            syncScreening(false);
        });
    }

    // B. Clinic Assessment & Diagnosis Form ([data-clinic-assess-form])
    const assessForm = document.querySelector("[data-clinic-assess-form]");
    if (assessForm) {
        const diagRadios = Array.from(assessForm.querySelectorAll("[data-diag-status-radio]"));
        const diagWrap = assessForm.querySelector("[data-diag-entry-wrap]");
        const diagText = assessForm.querySelector("#clinic-diagnosis-text");
        const diagSelect = assessForm.querySelector("[data-diag-select]");
        const planArea = assessForm.querySelector("[data-assess-plan]");
        const copyBtn = assessForm.querySelector("[data-copy-plan-to-reply]");

        function syncDiagnosis(isUserChange) {
            if (!diagRadios.length || !diagWrap) return;
            const picked = diagRadios.find(r => r.checked);
            const status = picked ? picked.value : "pending";
            const isPending = status === "pending";
            diagWrap.hidden = isPending;
            if (diagText) {
                diagText.required = !isPending;
                if (isPending && isUserChange) {
                    diagText.value = "";
                }
            }
            if (diagSelect && isPending && isUserChange) {
                diagSelect.value = "";
            }
        }

        diagRadios.forEach(r => r.addEventListener("change", () => syncDiagnosis(true)));
        syncDiagnosis(false);

        if (diagSelect && diagText) {
            diagSelect.addEventListener("change", () => {
                if (diagSelect.value === "other") {
                    diagText.value = "";
                    diagText.focus();
                } else if (diagSelect.value !== "") {
                    const opt = diagSelect.options[diagSelect.selectedIndex];
                    if (opt) diagText.value = opt.textContent || "";
                }
            });
        }

        if (copyBtn && planArea) {
            copyBtn.addEventListener("click", () => {
                const replyBox = document.getElementById("consult-reply-input");
                const planText = planArea.value.trim();
                if (!replyBox) return;
                if (!planText) {
                    planArea.focus();
                    return;
                }
                const existing = replyBox.value.trim();
                if (!existing) {
                    replyBox.value = planText;
                } else if (!existing.includes(planText)) {
                    replyBox.value = existing + "\n\n" + planText;
                }
                const dock = document.getElementById("send-guidance") || replyBox;
                dock.scrollIntoView({ behavior: "smooth", block: "center" });
                window.setTimeout(() => replyBox.focus(), 220);
                const prevLabel = copyBtn.textContent;
                copyBtn.textContent = "Copied to guidance box ✓";
                window.setTimeout(() => { copyBtn.textContent = prevLabel; }, 2000);
            });
        }
    }

    // --- 26. Digital ECG Review Editor (live R-R auto-calc) & Quick Impression Chips ---
    document.querySelectorAll("[data-ecg-editor]").forEach(editor => {
        const hrInput = editor.querySelector('[data-ecg-input="hr"]');
        const rrInput = editor.querySelector('[data-ecg-input="rr"]');
        if (!hrInput || !rrInput) return;

        rrInput.addEventListener("input", () => {
            rrInput.dataset.ecgAuto = rrInput.value.trim() === "" ? "1" : "";
        });

        hrInput.addEventListener("input", () => {
            const hrVal = Number(hrInput.value.trim());
            const canAuto = rrInput.value.trim() === "" || rrInput.dataset.ecgAuto === "1";
            if (canAuto && Number.isFinite(hrVal) && hrVal >= 30 && hrVal <= 240) {
                rrInput.value = String(Math.round(60000 / hrVal));
                rrInput.dataset.ecgAuto = "1";
            } else if (rrInput.dataset.ecgAuto === "1" && hrInput.value.trim() === "") {
                rrInput.value = "";
            }
        });
    });

    document.querySelectorAll("[data-interp-group]").forEach(group => {
        const textarea = group.querySelector("[data-interp-textarea]");
        const chips = Array.from(group.querySelectorAll("[data-interp-chip]"));
        if (!textarea || !chips.length) return;

        function syncChipStates() {
            const currentLower = textarea.value.toLowerCase();
            chips.forEach(chip => {
                const phrase = (chip.getAttribute("data-interp-chip") || "").trim();
                const present = phrase !== "" && currentLower.includes(phrase.toLowerCase());
                chip.classList.toggle("is-active", present);
                chip.setAttribute("aria-pressed", present ? "true" : "false");
            });
        }

        chips.forEach(chip => {
            chip.addEventListener("click", () => {
                const phrase = (chip.getAttribute("data-interp-chip") || "").trim();
                if (!phrase) return;
                const val = textarea.value;
                const escaped = phrase.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
                const rx = new RegExp(`(?:^|\\n)\\s*${escaped}\\.?\\s*(?=\\n|$)`, "i");
                if (rx.test(val)) {
                    textarea.value = val.replace(rx, "\n").replace(/\n{2,}/g, "\n").trim();
                } else if (val.toLowerCase().includes(phrase.toLowerCase())) {
                    textarea.value = val.replace(new RegExp(escaped + "\\.?", "i"), "").replace(/\s{2,}/g, " ").trim();
                } else {
                    const trimmed = val.trim();
                    textarea.value = trimmed ? `${trimmed}\n${phrase}.` : `${phrase}.`;
                }
                syncChipStates();
                textarea.focus();
            });
        });

        textarea.addEventListener("input", syncChipStates);
        syncChipStates();
    });

    // --- 27. Animated ECG Rhythm Canvas (canvas[data-ecg-wave]) ---
    // Synthesizes a smooth physiological P-QRS-T waveform paced strictly to the recorded Heart Rate,
    // PR interval, and QRS duration, with a subtle blue "Now" highlight cursor and zero inline CSS.
    const ecgCanvases = Array.from(document.querySelectorAll("canvas[data-ecg-wave]"));
    if (ecgCanvases.length) {
        const prefersReduced = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;

        function gaussian(x, mu, sigma) {
            const d = (x - mu) / sigma;
            return Math.exp(-0.5 * d * d);
        }

        function ecgSampleAtPhase(phase, prSec, qrsSec, rrSec, rhythmMode, beatIdx) {
            // Normalize local beat phase t in [0, rrSec) with QRS centered at rCenter
            const rCenter = Math.min(0.42 * rrSec, Math.max(0.20, prSec + 0.08));
            const t = phase * rrSec;
            const qrsScale = Math.max(0.75, Math.min(1.65, qrsSec / 0.095));

            let y = 0;
            if (rhythmMode === "afib") {
                // Fine irregular atrial baseline instead of organized P-wave
                y += 0.032 * Math.sin(t * 42 + beatIdx * 1.7) + 0.022 * Math.cos(t * 68 + beatIdx);
            } else {
                const pCenter = Math.max(0.05, rCenter - prSec * 0.72);
                y += 0.13 * gaussian(t, pCenter, 0.026);
            }

            // QRS complex (Q dip, tall crisp R spike, S nadir)
            const isPvcBeat = rhythmMode === "pvc" && (beatIdx % 4 === 3);
            if (isPvcBeat) {
                y -= 0.12 * gaussian(t, rCenter - 0.045, 0.018);
                y += 0.88 * gaussian(t, rCenter, 0.032);
                y -= 0.42 * gaussian(t, rCenter + 0.055, 0.028);
                y -= 0.20 * gaussian(t, rCenter + 0.24, 0.058);
                return y;
            }

            y -= 0.13 * gaussian(t, rCenter - 0.024 * qrsScale, 0.0085 * qrsScale);
            y += 1.00 * gaussian(t, rCenter, 0.0115 * qrsScale);
            y -= 0.27 * gaussian(t, rCenter + 0.026 * qrsScale, 0.0105 * qrsScale);

            // ST segment & T wave
            const tCenter = Math.min(rrSec - 0.08, rCenter + Math.min(0.28, 0.22 + 0.06 * (rrSec - 0.7)));
            const tAmp = rhythmMode === "st_change" ? 0.15 : 0.24;
            if (rhythmMode === "st_change") {
                y -= 0.045 * gaussian(t, rCenter + 0.085, 0.036);
            }
            y += tAmp * gaussian(t, tCenter, 0.046);
            return y;
        }

        ecgCanvases.forEach(canvas => {
            const ctx = canvas.getContext("2d");
            if (!ctx) return;

            const hrRaw = Number(canvas.getAttribute("data-hr") || "72");
            const hr = Number.isFinite(hrRaw) && hrRaw >= 30 && hrRaw <= 240 ? hrRaw : 72;
            const prMs = Number(canvas.getAttribute("data-pr") || "164");
            const qrsMs = Number(canvas.getAttribute("data-qrs") || "94");
            const rhythm = (canvas.getAttribute("data-rhythm") || "sinus").toLowerCase();
            const isRecorded = canvas.getAttribute("data-recorded") === "1";

            const rrBase = 60 / hr;
            const prSec = Math.max(0.08, Math.min(0.32, (Number.isFinite(prMs) ? prMs : 164) / 1000));
            const qrsSec = Math.max(0.05, Math.min(0.20, (Number.isFinite(qrsMs) ? qrsMs : 94) / 1000));
            const visibleSeconds = 3.2; // ~3-4 beats across the strip, matching medical 25 mm/s rhythm preview

            let rafId = 0;
            let visible = true;
            let startTs = 0;

            function drawFrame(elapsedSec) {
                const rect = canvas.getBoundingClientRect();
                const cssW = Math.max(240, Math.round(rect.width || 480));
                const cssH = Math.max(100, Math.round(rect.height || 132));
                const dpr = Math.min(window.devicePixelRatio || 1, 2);
                const targetW = Math.round(cssW * dpr);
                const targetH = Math.round(cssH * dpr);
                if (canvas.width !== targetW || canvas.height !== targetH) {
                    canvas.width = targetW;
                    canvas.height = targetH;
                }

                ctx.save();
                ctx.scale(dpr, dpr);
                ctx.clearRect(0, 0, cssW, cssH);

                const baselineY = cssH * 0.63;
                const ampPx = cssH * 0.38;
                const axisY = cssH - 14;
                const nowX = cssW * 0.74;

                // Subtle horizontal baseline ticks along bottom (echoing Image 3 clean bottom track)
                ctx.beginPath();
                ctx.moveTo(0, axisY);
                ctx.lineTo(cssW, axisY);
                ctx.strokeStyle = "rgba(37, 86, 206, 0.16)";
                ctx.lineWidth = 1;
                ctx.stroke();

                // Sample continuous ECG waveform moving smoothly left across the window
                const step = 1.5;
                const grad = ctx.createLinearGradient(0, 0, cssW, 0);
                grad.addColorStop(0, "rgba(37, 86, 206, 0.22)");
                grad.addColorStop(0.22, "rgba(37, 86, 206, 0.62)");
                grad.addColorStop(0.62, isRecorded ? "#2556ce" : "rgba(37, 86, 206, 0.75)");
                grad.addColorStop(0.86, isRecorded ? "#1d4ed8" : "rgba(37, 86, 206, 0.72)");
                grad.addColorStop(1, "rgba(37, 86, 206, 0.24)");

                let cursorY = baselineY;
                const tickXs = [];

                ctx.beginPath();
                for (let x = 0; x <= cssW; x += step) {
                    const tWorld = elapsedSec - (nowX - x) * (visibleSeconds / cssW);
                    // Mild natural RR jitter only for clinician-verified AFib
                    const rawIdx = Math.floor(tWorld / rrBase);
                    const jitter = rhythm === "afib" ? 0.14 * Math.sin(rawIdx * 2.3) : 0;
                    const rrEff = Math.max(0.32, rrBase * (1 + jitter));
                    const localMod = ((tWorld % rrEff) + rrEff) % rrEff;
                    const phase = localMod / rrEff;
                    const yNorm = ecgSampleAtPhase(phase, prSec, qrsSec, rrEff, rhythm, rawIdx);
                    const y = baselineY - yNorm * ampPx;

                    if (x === 0) {
                        ctx.moveTo(x, y);
                    } else {
                        ctx.lineTo(x, y);
                    }

                    if (Math.abs(x - nowX) < step * 0.75) {
                        cursorY = y;
                    }
                    // Detect R-peak crossings to render clean subtle beat markers on bottom axis
                    if (yNorm > 0.82 && (!tickXs.length || x - tickXs[tickXs.length - 1] > 28)) {
                        tickXs.push(x);
                    }
                }

                ctx.strokeStyle = grad;
                ctx.lineWidth = 2.1;
                ctx.lineJoin = "round";
                ctx.lineCap = "round";
                ctx.stroke();

                // Small beat chevrons along the bottom baseline
                ctx.fillStyle = "rgba(37, 86, 206, 0.36)";
                tickXs.forEach(tx => {
                    ctx.beginPath();
                    ctx.arc(tx, axisY, 2.2, 0, Math.PI * 2);
                    ctx.fill();
                });

                // Subtle focal pulse dot right at the "Now" column
                ctx.beginPath();
                ctx.arc(nowX, cursorY, 6.5, 0, Math.PI * 2);
                ctx.fillStyle = "rgba(37, 86, 206, 0.18)";
                ctx.fill();

                ctx.beginPath();
                ctx.arc(nowX, cursorY, 3.2, 0, Math.PI * 2);
                ctx.fillStyle = "#2556ce";
                ctx.fill();

                ctx.restore();
            }

            if (prefersReduced) {
                drawFrame(1.4);
                return;
            }

            function loop(ts) {
                if (!visible) {
                    rafId = 0;
                    return;
                }
                if (!startTs) startTs = ts;
                drawFrame((ts - startTs) / 1000);
                rafId = window.requestAnimationFrame(loop);
            }

            if ("IntersectionObserver" in window) {
                const io = new IntersectionObserver(entries => {
                    visible = entries.some(e => e.isIntersecting);
                    if (visible && !rafId) {
                        rafId = window.requestAnimationFrame(loop);
                    }
                }, { threshold: 0.05 });
                io.observe(canvas);
            }
            rafId = window.requestAnimationFrame(loop);
        });
    }

    // --- 28. Chest X-Ray Inline Film Toggles & Full-Screen Lightbox Viewer ---
    // 100% CSP-compliant: uses CSS class toggles for inline previews and Canvas 2D transforms/filters
    // inside the full-screen lightbox (zero element.style mutations).
    document.querySelectorAll("[data-xray-inline-stage]").forEach(stage => {
        const img = stage.querySelector("[data-xray-inline-img]");
        if (!img) return;
        stage.querySelectorAll("[data-xray-inline-toggle]").forEach(btn => {
            btn.addEventListener("click", () => {
                const mode = btn.getAttribute("data-xray-inline-toggle");
                const cls = mode === "invert" ? "is-film-inverted" : "is-film-contrast";
                const active = img.classList.toggle(cls);
                btn.classList.toggle("is-active", active);
                btn.setAttribute("aria-pressed", active ? "true" : "false");
            });
        });
    });

    const lbModal = document.querySelector("[data-xray-lightbox]");
    if (lbModal) {
        const lbCanvas = lbModal.querySelector("[data-xray-canvas]");
        const lbPdf = lbModal.querySelector("[data-xray-pdf]");
        const lbStage = lbModal.querySelector("[data-xray-stage]");
        const lbTitle = lbModal.querySelector("[data-xray-lb-title]");
        const lbMeta = lbModal.querySelector("[data-xray-lb-meta]");
        const lbDownload = lbModal.querySelector("[data-xray-lb-download]");
        const lbLoading = lbModal.querySelector("[data-xray-loading]");
        const lbZoomLabel = lbModal.querySelector("[data-xray-zoom-label]");
        const lbBright = lbModal.querySelector("[data-xray-brightness]");
        const lbContrast = lbModal.querySelector("[data-xray-contrast]");
        const lbInvertBtn = lbModal.querySelector('[data-xray-action="invert"]');
        const lbCloseBtn = lbModal.querySelector("[data-xray-close]");
        const lbImgOnlyEls = Array.from(lbModal.querySelectorAll("[data-xray-img-only]"));
        const ctx = lbCanvas ? lbCanvas.getContext("2d") : null;

        let loadedImg = null;
        let currentKind = "image";
        let lastTrigger = null;
        let state = { zoom: 1, panX: 0, panY: 0, rotateDeg: 0, brightness: 100, contrast: 100, inverted: false };
        const pointers = new Map();
        let dragAnchor = null;
        let pinchStartDist = 0;
        let pinchStartZoom = 1;
        let lastTapTs = 0;

        function syncHud() {
            if (lbZoomLabel) lbZoomLabel.textContent = `${Math.round(state.zoom * 100)}%`;
            if (lbBright) lbBright.value = String(state.brightness);
            if (lbContrast) lbContrast.value = String(state.contrast);
            if (lbInvertBtn) {
                lbInvertBtn.classList.toggle("is-active", state.inverted);
                lbInvertBtn.setAttribute("aria-pressed", state.inverted ? "true" : "false");
            }
        }

        function resetView() {
            state = { zoom: 1, panX: 0, panY: 0, rotateDeg: 0, brightness: 100, contrast: 100, inverted: false };
            syncHud();
            renderLightbox();
        }

        function clampZoom(z) {
            return Math.max(0.5, Math.min(4.5, Math.round(z * 100) / 100));
        }

        function renderLightbox() {
            if (!lbCanvas || !lbStage || !ctx || lbModal.hidden) return;
            const rect = lbStage.getBoundingClientRect();
            const cssW = Math.max(240, Math.round(rect.width));
            const cssH = Math.max(220, Math.round(rect.height));
            const dpr = Math.min(window.devicePixelRatio || 1, 2);
            const targetW = Math.round(cssW * dpr);
            const targetH = Math.round(cssH * dpr);
            if (lbCanvas.width !== targetW || lbCanvas.height !== targetH) {
                lbCanvas.width = targetW;
                lbCanvas.height = targetH;
            }

            ctx.save();
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            ctx.fillStyle = "#070b14";
            ctx.fillRect(0, 0, cssW, cssH);

            if (loadedImg && loadedImg.naturalWidth > 0) {
                const swapped = state.rotateDeg % 180 !== 0;
                const imgW = swapped ? loadedImg.naturalHeight : loadedImg.naturalWidth;
                const imgH = swapped ? loadedImg.naturalWidth : loadedImg.naturalHeight;
                const pad = 28;
                const fitScale = Math.min((cssW - pad) / imgW, (cssH - pad) / imgH);
                const drawScale = fitScale * state.zoom;

                ctx.translate(cssW / 2 + state.panX, cssH / 2 + state.panY);
                ctx.rotate((state.rotateDeg * Math.PI) / 180);
                ctx.scale(drawScale, drawScale);

                const filterStr = `brightness(${state.brightness}%) contrast(${state.contrast}%)${state.inverted ? " invert(1)" : ""}`;
                if ("filter" in ctx) {
                    ctx.filter = filterStr;
                }
                lbCanvas.classList.toggle("is-film-inverted", state.inverted && !("filter" in ctx));
                ctx.drawImage(loadedImg, -loadedImg.naturalWidth / 2, -loadedImg.naturalHeight / 2);
            }
            ctx.restore();
        }

        function openLightbox(trigger) {
            const src = trigger.getAttribute("data-xray-src") || trigger.getAttribute("href") || "";
            if (!src) return;
            lastTrigger = trigger;
            currentKind = (trigger.getAttribute("data-xray-kind") || "image").toLowerCase() === "pdf" ? "pdf" : "image";
            const dlSrc = trigger.getAttribute("data-xray-download") || src.replace(/([?&])inline=1/, "$1download=1");
            if (lbTitle) lbTitle.textContent = trigger.getAttribute("data-xray-title") || "Clinical Document Viewer";
            if (lbMeta) lbMeta.textContent = trigger.getAttribute("data-xray-meta") || "";
            if (lbDownload) lbDownload.setAttribute("href", dlSrc);

            const isPdf = currentKind === "pdf";
            lbModal.classList.toggle("is-pdf", isPdf);
            lbImgOnlyEls.forEach(el => { el.hidden = isPdf; });
            if (lbCanvas) lbCanvas.hidden = isPdf;
            if (lbPdf) {
                lbPdf.hidden = !isPdf;
                lbPdf.src = isPdf ? src : "about:blank";
            }

            loadedImg = null;
            lbModal.hidden = false;
            document.body.classList.add("xray-lb-open");

            if (isPdf) {
                if (lbLoading) lbLoading.hidden = true;
                lbCloseBtn?.focus();
                return;
            }

            if (lbLoading) {
                lbLoading.textContent = "Loading scan…";
                lbLoading.hidden = false;
            }
            resetView();

            const img = new Image();
            img.onload = () => {
                loadedImg = img;
                if (lbLoading) lbLoading.hidden = true;
                renderLightbox();
            };
            img.onerror = () => {
                if (lbLoading) {
                    lbLoading.textContent = "Could not display scan preview. Use Download above.";
                    lbLoading.hidden = false;
                }
            };
            img.src = src;
            lbCloseBtn?.focus();
        }

        function closeLightbox() {
            if (lbModal.hidden) return;
            lbModal.hidden = true;
            lbModal.classList.remove("is-pdf");
            document.body.classList.remove("xray-lb-open");
            if (lbPdf) {
                lbPdf.hidden = true;
                lbPdf.src = "about:blank";
            }
            pointers.clear();
            dragAnchor = null;
            if (lbLoading) {
                lbLoading.textContent = "Loading scan…";
                lbLoading.hidden = true;
            }
            lastTrigger?.focus();
        }

        document.addEventListener("click", ev => {
            const opener = ev.target.closest("[data-xray-open]");
            if (opener) {
                ev.preventDefault();
                openLightbox(opener);
            }
        });

        lbCloseBtn?.addEventListener("click", closeLightbox);
        document.addEventListener("keydown", ev => {
            if (!lbModal.hidden && ev.key === "Escape") {
                ev.preventDefault();
                closeLightbox();
            }
        });

        lbModal.querySelectorAll("[data-xray-action]").forEach(btn => {
            btn.addEventListener("click", () => {
                const act = btn.getAttribute("data-xray-action");
                if (act === "zoom-in") {
                    state.zoom = clampZoom(state.zoom + 0.25);
                } else if (act === "zoom-out") {
                    state.zoom = clampZoom(state.zoom - 0.25);
                    if (state.zoom <= 1) { state.panX = 0; state.panY = 0; }
                } else if (act === "rotate") {
                    state.rotateDeg = (state.rotateDeg + 90) % 360;
                } else if (act === "invert") {
                    state.inverted = !state.inverted;
                } else if (act === "reset") {
                    resetView();
                    return;
                }
                syncHud();
                renderLightbox();
            });
        });

        lbBright?.addEventListener("input", () => {
            state.brightness = Number(lbBright.value) || 100;
            renderLightbox();
        });
        lbContrast?.addEventListener("input", () => {
            state.contrast = Number(lbContrast.value) || 100;
            renderLightbox();
        });

        lbStage?.addEventListener("wheel", ev => {
            if (lbModal.hidden || currentKind !== "image") return;
            ev.preventDefault();
            const delta = ev.deltaY < 0 ? 0.18 : -0.18;
            state.zoom = clampZoom(state.zoom + delta);
            if (state.zoom <= 1) { state.panX = 0; state.panY = 0; }
            syncHud();
            renderLightbox();
        }, { passive: false });

        lbStage?.addEventListener("pointerdown", ev => {
            if (lbModal.hidden || currentKind !== "image") return;
            lbStage.setPointerCapture?.(ev.pointerId);
            pointers.set(ev.pointerId, { x: ev.clientX, y: ev.clientY });
            if (pointers.size === 1) {
                const now = Date.now();
                if (now - lastTapTs < 300) {
                    state.zoom = state.zoom > 1.3 ? 1 : 2;
                    if (state.zoom === 1) { state.panX = 0; state.panY = 0; }
                    syncHud();
                    renderLightbox();
                    lastTapTs = 0;
                    return;
                }
                lastTapTs = now;
                dragAnchor = { x: ev.clientX - state.panX, y: ev.clientY - state.panY };
            } else if (pointers.size === 2) {
                const pts = Array.from(pointers.values());
                pinchStartDist = Math.hypot(pts[1].x - pts[0].x, pts[1].y - pts[0].y);
                pinchStartZoom = state.zoom;
                dragAnchor = null;
            }
        });

        lbStage?.addEventListener("pointermove", ev => {
            if (!pointers.has(ev.pointerId)) return;
            pointers.set(ev.pointerId, { x: ev.clientX, y: ev.clientY });
            if (pointers.size === 1 && dragAnchor) {
                state.panX = ev.clientX - dragAnchor.x;
                state.panY = ev.clientY - dragAnchor.y;
                renderLightbox();
            } else if (pointers.size === 2 && pinchStartDist > 0) {
                const pts = Array.from(pointers.values());
                const dist = Math.hypot(pts[1].x - pts[0].x, pts[1].y - pts[0].y);
                state.zoom = clampZoom(pinchStartZoom * (dist / pinchStartDist));
                syncHud();
                renderLightbox();
            }
        });

        const endPointer = ev => {
            pointers.delete(ev.pointerId);
            if (pointers.size < 2) pinchStartDist = 0;
            if (pointers.size === 1) {
                const p = Array.from(pointers.values())[0];
                dragAnchor = { x: p.x - state.panX, y: p.y - state.panY };
            } else {
                dragAnchor = null;
            }
        };
        lbStage?.addEventListener("pointerup", endPointer);
        lbStage?.addEventListener("pointercancel", endPointer);

        window.addEventListener("resize", () => {
            if (!lbModal.hidden) renderLightbox();
        });
    }

    // --- 29. Past Medical History Progress Switcher ([data-pmh-progress-card]) ---
    document.querySelectorAll("[data-pmh-progress-card]").forEach(card => {
        const tabs = Array.from(card.querySelectorAll("[data-pmh-mode]"));
        const pctOut = card.querySelector("[data-pmh-pct-out]");
        const kickerOut = card.querySelector("[data-pmh-kicker-out]");
        const statusOut = card.querySelector("[data-pmh-status-out]");
        if (!tabs.length || !pctOut) return;

        tabs.forEach(tab => {
            tab.addEventListener("click", () => {
                tabs.forEach(t => {
                    const active = t === tab;
                    t.classList.toggle("is-active", active);
                    t.setAttribute("aria-selected", active ? "true" : "false");
                });
                pctOut.textContent = tab.getAttribute("data-pmh-pct") || "";
                if (kickerOut) kickerOut.textContent = tab.getAttribute("data-pmh-kicker") || "";
                if (statusOut) statusOut.textContent = tab.getAttribute("data-pmh-status") || "";
            });
        });
    });

    // --- 30. Consultations Live Filter Chips ([data-cf-scope]) ---
    document.querySelectorAll("[data-cf-scope]").forEach(scope => {
        const chips = Array.from(scope.querySelectorAll("[data-cf-filter]"));
        const items = Array.from(scope.querySelectorAll("[data-cf-item]"));
        const emptyMsg = scope.querySelector("[data-cf-empty]");
        const cycleBtn = scope.querySelector("[data-cf-cycle]");
        if (!chips.length) return;

        function applyFilter(mode) {
            chips.forEach(ch => {
                const on = ch.getAttribute("data-cf-filter") === mode;
                ch.classList.toggle("is-selected", on);
                ch.setAttribute("aria-selected", on ? "true" : "false");
            });
            let shown = 0;
            items.forEach(card => {
                const st = card.getAttribute("data-cf-state") || "";
                const match = mode === "all"
                    || (mode === "replied" && st === "replied")
                    || (mode === "active" && st !== "closed")
                    || (mode === "closed" && st === "closed");
                card.hidden = !match;
                if (match) shown++;
            });
            if (emptyMsg) {
                emptyMsg.hidden = items.length === 0 || shown > 0;
            }
        }

        chips.forEach(ch => {
            ch.addEventListener("click", () => applyFilter(ch.getAttribute("data-cf-filter") || "all"));
        });

        cycleBtn?.addEventListener("click", () => {
            const idx = chips.findIndex(ch => ch.classList.contains("is-selected"));
            const next = chips[(idx + 1) % chips.length];
            if (next) applyFilter(next.getAttribute("data-cf-filter") || "all");
        });
    });

    // --- 31. Clinic Daily BP Rounds ("Scan BP sheet") Capture & Split Division Review ---
    // A. Capture & Upload Controller ([data-bp-capture])
    const bpCapture = document.querySelector("[data-bp-capture]");
    if (bpCapture) {
        const bpEndpoint = bpCapture.getAttribute("data-bp-endpoint") || window.location.href;
        const bpCsrf = bpCapture.getAttribute("data-csrf") || (bpCapture.querySelector('input[name="csrf_token"]')?.value ?? "");
        const bpForm = bpCapture.querySelector("[data-bp-upload-form]");
        const idemInput = bpCapture.querySelector('input[name="idempotency_key"]');
        const defaultOfficeSel = bpCapture.querySelector("[data-bp-default-office]");
        const defaultDateInp = bpCapture.querySelector("[data-bp-default-date]");
        const manualOfficeInp = bpCapture.querySelector("[data-bp-manual-office]");
        const manualDateInp = bpCapture.querySelector("[data-bp-manual-date]");
        const fileInput = bpCapture.querySelector("[data-bp-file-input]");
        const nativeCamInput = bpCapture.querySelector("[data-bp-native-cam]");
        const dropzone = bpCapture.querySelector("[data-bp-dropzone]");
        const readingBanner = bpCapture.querySelector("[data-bp-reading]");
        const readingSub = bpCapture.querySelector("[data-bp-reading-sub]");
        const ocrStageEls = Array.from(bpCapture.querySelectorAll("[data-bp-stage]"));
        const STAGE_SUBS = [
            "Sending scan securely to local portal storage…",
            "Checking page clarity and orientation…",
            "Reading division headings, employee names, and BP pairs…",
            "Matching employees against DepEd RO I roster…",
        ];
        let bpStageTimer = 0;
        let bpStageIdx = 0;

        function setBpStage(idx) {
            bpStageIdx = Math.max(0, Math.min(ocrStageEls.length - 1, idx));
            ocrStageEls.forEach((el, i) => {
                el.classList.toggle("is-done", i < bpStageIdx);
                el.classList.toggle("is-active", i === bpStageIdx);
            });
            if (readingSub && STAGE_SUBS[bpStageIdx]) {
                readingSub.textContent = STAGE_SUBS[bpStageIdx];
            }
        }

        function setBpReading(active) {
            bpSubmitting = active;
            if (readingBanner) readingBanner.hidden = !active;
            window.clearInterval(bpStageTimer);
            if (active) {
                setBpStage(0);
                bpStageTimer = window.setInterval(() => {
                    if (bpStageIdx < ocrStageEls.length - 1) {
                        setBpStage(bpStageIdx + 1);
                    }
                }, 1300);
            }
            bpCapture.querySelectorAll("button").forEach(btn => {
                if (!btn.closest("[data-bp-cam-modal]")) {
                    btn.disabled = active;
                }
            });
            if (dropzone) dropzone.classList.toggle("is-busy", active);
        }
        const errorBox = bpCapture.querySelector("[data-bp-error-box]");
        const errorMsg = bpCapture.querySelector("[data-bp-error]");
        const retryBar = bpCapture.querySelector("[data-bp-retry-bar]");
        const camOpenBtns = Array.from(bpCapture.querySelectorAll("[data-bp-cam-open], [data-bp-retry-cam]"));
        const fileTriggerBtns = Array.from(bpCapture.querySelectorAll("[data-bp-file-trigger]"));
        const nativeTriggers = Array.from(bpCapture.querySelectorAll("[data-bp-native-trigger]"));

        const camModal = bpCapture.querySelector("[data-bp-cam-modal]");
        const camLiveStage = bpCapture.querySelector('[data-bp-cam-stage="live"]');
        const camPreviewStage = bpCapture.querySelector('[data-bp-cam-stage="preview"]');
        const camVideo = bpCapture.querySelector("[data-bp-cam-video]");
        const camList = bpCapture.querySelector("[data-bp-cam-list]");
        const camFlash = bpCapture.querySelector("[data-bp-cam-flash]");
        const camErrBox = bpCapture.querySelector("[data-bp-cam-error]");
        const camErrTitle = bpCapture.querySelector("[data-bp-cam-error-title]");
        const camErrCopy = bpCapture.querySelector("[data-bp-cam-error-copy]");
        const camCaptureBtn = bpCapture.querySelector("[data-bp-cam-capture]");
        const camCloseBtns = Array.from(bpCapture.querySelectorAll("[data-bp-cam-close]"));
        const camRetakeBtns = Array.from(bpCapture.querySelectorAll("[data-bp-cam-retake]"));
        const camConfirmBtn = bpCapture.querySelector("[data-bp-cam-confirm]");
        const camPreviewImg = bpCapture.querySelector("[data-bp-cam-preview-img]");
        const camPreviewMeta = bpCapture.querySelector("[data-bp-cam-preview-meta]");

        let bpSubmitting = false;
        let bpStream = null;
        let bpLastDeviceId = "";
        let bpPendingShot = null; // { blob, bytes, name, mime, url, fromNative }

        function syncManualDefaults() {
            if (manualOfficeInp && defaultOfficeSel) manualOfficeInp.value = defaultOfficeSel.value;
            if (manualDateInp && defaultDateInp) manualDateInp.value = defaultDateInp.value;
        }
        defaultOfficeSel?.addEventListener("change", syncManualDefaults);
        defaultDateInp?.addEventListener("change", syncManualDefaults);
        syncManualDefaults();

        function freshIdemKey() {
            const bytes = new Uint8Array(12);
            if (window.crypto && typeof window.crypto.getRandomValues === "function") {
                window.crypto.getRandomValues(bytes);
            } else {
                for (let i = 0; i < bytes.length; i++) bytes[i] = Math.floor(Math.random() * 256);
            }
            return "bpr_" + Array.from(bytes, b => b.toString(16).padStart(2, "0")).join("");
        }

        function bpBytesToBase64(uint8) {
            let binary = "";
            const step = 0x8000;
            for (let i = 0; i < uint8.length; i += step) {
                binary += String.fromCharCode.apply(null, uint8.subarray(i, i + step));
            }
            return btoa(binary);
        }

        function formatBpSize(bytes) {
            return bytes >= 1024 * 1024
                ? (bytes / (1024 * 1024)).toFixed(2) + " MB"
                : Math.max(1, Math.round(bytes / 1024)) + " KB";
        }

        function validateBpFile(f) {
            if (!f) return "Choose a PDF, JPG, or PNG BP round sheet.";
            if (f.size < 1) return "The selected file is empty.";
            if (f.size > MAX_UPLOAD_BYTES) return "File exceeds the 8 MB limit (" + formatBpSize(f.size) + ").";
            const mimeOk = f.type ? ALLOWED_MIME.has(f.type) : false;
            const extOk = ALLOWED_EXT.test(f.name || "");
            if (!mimeOk && !extOk) return "Unsupported file type. Upload a PDF, JPG, or PNG BP sheet.";
            return "";
        }

        function setBpError(message, showRetry = false) {
            if (!errorBox || !errorMsg) return;
            if (!message) {
                errorBox.hidden = true;
                errorMsg.textContent = "";
                if (retryBar) retryBar.hidden = true;
                return;
            }
            errorMsg.textContent = message;
            errorBox.hidden = false;
            if (retryBar) retryBar.hidden = !showRetry;
        }

        function clearBpPendingShot() {
            if (bpPendingShot && bpPendingShot.url) {
                URL.revokeObjectURL(bpPendingShot.url);
            }
            bpPendingShot = null;
            if (camPreviewImg) camPreviewImg.removeAttribute("src");
        }

        function setBpCamStage(stage) {
            if (camLiveStage) camLiveStage.hidden = stage !== "live";
            if (camPreviewStage) camPreviewStage.hidden = stage !== "preview";
        }

        function setBpCamErr(title, copy) {
            if (!camErrBox) return;
            if (!title) {
                camErrBox.hidden = true;
                return;
            }
            if (camErrTitle) camErrTitle.textContent = title;
            if (camErrCopy) camErrCopy.textContent = copy || "";
            camErrBox.hidden = false;
        }

        function stopBpTracks() {
            if (bpStream) {
                bpStream.getTracks().forEach(t => {
                    t.onended = null;
                    t.stop();
                });
                bpStream = null;
            }
            if (camVideo) camVideo.srcObject = null;
            if (camCaptureBtn) camCaptureBtn.disabled = true;
        }

        function closeBpCam() {
            stopBpTracks();
            clearBpPendingShot();
            setBpCamErr("");
            setBpCamStage("live");
            if (camModal) camModal.hidden = true;
            document.body.classList.remove("cam-open");
        }

        async function refreshBpCamList(activeId) {
            if (!navigator.mediaDevices?.enumerateDevices || !camList) return;
            const devs = (await navigator.mediaDevices.enumerateDevices()).filter(d => d.kind === "videoinput");
            camList.replaceChildren(...devs.map((d, i) => {
                const lbl = (d.label || "").replace(/\s*\([^)]*\)/g, "").replace(/\bcamera\b/gi, "").trim();
                return new Option(lbl ? lbl.slice(0, 18) : ("Camera " + (i + 1)), d.deviceId);
            }));
            if (activeId && devs.some(d => d.deviceId === activeId)) {
                camList.value = activeId;
            } else if (camList.options[0]) {
                camList.value = camList.options[0].value;
            }
            if (camList.value) bpLastDeviceId = camList.value;
            const wrap = camList.closest(".cam-lens-wrap");
            if (wrap) wrap.hidden = devs.length <= 1;
        }

        async function openBpCam(deviceId = "") {
            if (bpSubmitting || !camModal || !camVideo) return;
            setBpError("");
            clearBpPendingShot();
            camModal.hidden = false;
            document.body.classList.add("cam-open");
            setBpCamStage("live");
            setBpCamErr("");
            if (!navigator.mediaDevices?.getUserMedia) {
                setBpCamErr("Live camera unavailable here", "Use your phone’s built-in camera below or upload a BP sheet file.");
                return;
            }
            stopBpTracks();
            try {
                const preferred = deviceId || bpLastDeviceId;
                const videoConstraint = preferred
                    ? { deviceId: { exact: preferred }, width: { ideal: 2048 }, height: { ideal: 1536 } }
                    : { facingMode: { ideal: "environment" }, width: { ideal: 2048 }, height: { ideal: 1536 } };
                try {
                    bpStream = await navigator.mediaDevices.getUserMedia({ video: videoConstraint, audio: false });
                } catch (err) {
                    if (preferred) {
                        bpStream = await navigator.mediaDevices.getUserMedia({
                            video: { facingMode: { ideal: "environment" }, width: { ideal: 2048 }, height: { ideal: 1536 } },
                            audio: false,
                        });
                    } else {
                        throw err;
                    }
                }
                const track = bpStream.getVideoTracks()[0];
                if (track) {
                    track.onended = () => {
                        stopBpTracks();
                        setBpCamErr("Camera disconnected", "Tap Phone cam or Files below.");
                    };
                }
                camVideo.srcObject = bpStream;
                await camVideo.play().catch(() => {});
                await refreshBpCamList(track ? track.getSettings().deviceId : "");
                if (camCaptureBtn) camCaptureBtn.disabled = !(camVideo.videoWidth > 0);
            } catch {
                stopBpTracks();
                setBpCamErr("Camera permission needed", "Allow camera access in your browser, or use Phone cam / Files below.");
            }
        }

        function openBpPreviewShot(blob, name, mime, dimsText, fromNative) {
            clearBpPendingShot();
            const url = URL.createObjectURL(blob);
            bpPendingShot = { blob, name, mime, url, fromNative };
            if (camPreviewImg) camPreviewImg.src = url;
            if (camPreviewMeta) {
                camPreviewMeta.textContent = (dimsText ? dimsText + " · " : "") + formatBpSize(blob.size) + " · Verify all rows are sharp";
            }
            if (camModal) camModal.hidden = false;
            document.body.classList.add("cam-open");
            setBpCamStage("preview");
        }

        function postBpXhr(body, contentType) {
            return new Promise((resolve, reject) => {
                const xhr = new XMLHttpRequest();
                xhr.open("POST", bpEndpoint, true);
                xhr.withCredentials = true;
                xhr.timeout = 120000;
                xhr.setRequestHeader("X-Requested-With", "fetch");
                if (contentType) xhr.setRequestHeader("Content-Type", contentType);
                if (xhr.upload) {
                    xhr.upload.onprogress = evt => {
                        if (evt.lengthComputable && evt.total > 0) {
                            portalScanStage.setUploadFraction(evt.loaded / evt.total, 0, 1);
                        }
                    };
                }
                xhr.onload = () => {
                    let data = null;
                    try { data = JSON.parse(xhr.responseText); } catch { data = null; }
                    resolve({ status: xhr.status, ok: xhr.status >= 200 && xhr.status < 300, data });
                };
                xhr.onerror = () => reject(new Error("network"));
                xhr.ontimeout = () => reject(new Error("timeout"));
                xhr.send(body);
            });
        }

        async function submitBpFile(fileOrBlob, fileName, mimeHint) {
            if (bpSubmitting) return;
            const err = validateBpFile(fileOrBlob);
            if (err) {
                setBpError(err, false);
                return;
            }
            setBpError("");
            setBpReading(true);

            const name = fileName || fileOrBlob.name || "bp-sheet.jpg";
            const mime = mimeHint || fileOrBlob.type || (/\.pdf$/i.test(name) ? "application/pdf" : (/\.png$/i.test(name) ? "image/png" : "image/jpeg"));
            portalScanStage.start({
                mode: "bp",
                pill: "Daily BP Rounds",
                title: "Reading BP sheet…",
                file: fileOrBlob,
            });
            let rawBytes = null;
            try {
                rawBytes = new Uint8Array(await fileOrBlob.arrayBuffer());
            } catch {
                rawBytes = null;
            }

            const idem = idemInput ? idemInput.value : freshIdemKey();
            const defOffice = defaultOfficeSel ? defaultOfficeSel.value : "";
            const defDate = defaultDateInp ? defaultDateInp.value : "";

            const fd = new FormData();
            fd.append("csrf_token", bpCsrf);
            fd.append("action", "bp_scan_upload");
            fd.append("response_mode", "json");
            fd.append("idempotency_key", idem);
            fd.append("default_office", defOffice);
            fd.append("default_date", defDate);
            fd.append("bp_sheet_file", rawBytes ? new Blob([rawBytes], { type: mime }) : fileOrBlob, name);

            let res = null;
            let transportFailed = false;
            try {
                res = await postBpXhr(fd, null);
            } catch {
                transportFailed = true;
            }

            const msgText = (res && res.data && res.data.message) ? String(res.data.message) : "";
            const shouldFallbackB64 = transportFailed
                || (res && !res.ok && (res.status === 400 || res.status === 502 || /upload could not be completed|interrupted|empty/i.test(msgText)));

            if (shouldFallbackB64 && rawBytes && rawBytes.byteLength > 0 && rawBytes.byteLength <= MAX_UPLOAD_BYTES) {
                const params = new URLSearchParams();
                params.set("csrf_token", bpCsrf);
                params.set("action", "bp_scan_upload");
                params.set("response_mode", "json");
                params.set("idempotency_key", idem);
                params.set("default_office", defOffice);
                params.set("default_date", defDate);
                params.set("file_name", name);
                params.set("file_b64", bpBytesToBase64(rawBytes));
                try {
                    res = await postBpXhr(params.toString(), "application/x-www-form-urlencoded; charset=UTF-8");
                    transportFailed = false;
                } catch {
                    transportFailed = true;
                }
            }

            if (res && res.ok && res.data && res.data.ok && res.data.redirect_url) {
                const rowCnt = Number(res.data.row_count || 0);
                portalScanStage.celebrate({
                    pill: "BP Sheet Ready",
                    title: rowCnt > 0
                        ? `Extracted ${rowCnt} BP ${rowCnt === 1 ? "reading" : "readings"}!`
                        : "BP round draft ready!",
                    sub: "Opening split division review…",
                    chips: Array.isArray(res.data.extracted_preview) ? res.data.extracted_preview : [],
                    redirectUrl: res.data.redirect_url,
                    ctaLabel: "Open division review →",
                    delayMs: 1150,
                });
                return;
            }

            // Failed (blurry scan, unrelated document, or network error): unlock and rotate idempotency key for clean retry.
            portalScanStage.close();
            if (idemInput) idemInput.value = freshIdemKey();
            setBpReading(false);
            if (transportFailed) {
                setBpError("Could not reach the portal server. Check your connection and try again.", true);
            } else {
                const serverMsg = (res && res.data && res.data.message)
                    ? String(res.data.message)
                    : "Could not read that BP sheet. Please try again or start a manual draft.";
                const wantsRetry = Boolean(res && res.data && res.data.retry);
                setBpError(serverMsg, wantsRetry);
            }
        }

        if (bpForm) {
            bpForm.addEventListener("submit", ev => {
                ev.preventDefault();
                if (fileInput && fileInput.files && fileInput.files[0]) {
                    submitBpFile(fileInput.files[0]);
                }
            });
        }

        camOpenBtns.forEach(btn => btn.addEventListener("click", () => openBpCam()));
        camCloseBtns.forEach(btn => btn.addEventListener("click", closeBpCam));
        camList?.addEventListener("change", () => openBpCam(camList.value));
        camVideo?.addEventListener("loadedmetadata", () => {
            if (camCaptureBtn && camVideo.videoWidth > 0) camCaptureBtn.disabled = false;
        });

        fileTriggerBtns.forEach(btn => {
            btn.addEventListener("click", () => {
                if (bpSubmitting || !fileInput) return;
                closeBpCam();
                fileInput.click();
            });
        });

        nativeTriggers.forEach(btn => {
            btn.addEventListener("click", () => {
                if (bpSubmitting || !nativeCamInput) return;
                stopBpTracks();
                nativeCamInput.click();
            });
        });

        fileInput?.addEventListener("change", () => {
            const f = fileInput.files && fileInput.files[0];
            fileInput.value = "";
            if (f) submitBpFile(f);
        });

        // Native phone camera still opens Full-Page Preview with Retake before extraction!
        nativeCamInput?.addEventListener("change", () => {
            const f = nativeCamInput.files && nativeCamInput.files[0];
            nativeCamInput.value = "";
            if (!f) return;
            const err = validateBpFile(f);
            if (err) {
                closeBpCam();
                setBpError(err, false);
                return;
            }
            openBpPreviewShot(f, f.name || "bp-camera.jpg", f.type || "image/jpeg", "", true);
        });

        camCaptureBtn?.addEventListener("click", () => {
            if (!camVideo || camVideo.videoWidth < 1) return;
            if (camFlash) {
                camFlash.classList.remove("is-flashing");
                void camFlash.offsetWidth;
                camFlash.classList.add("is-flashing");
            }
            const maxDim = 2200;
            const scale = Math.min(1, maxDim / Math.max(camVideo.videoWidth, camVideo.videoHeight));
            const w = Math.max(1, Math.round(camVideo.videoWidth * scale));
            const h = Math.max(1, Math.round(camVideo.videoHeight * scale));
            const canvas = document.createElement("canvas");
            canvas.width = w;
            canvas.height = h;
            const ctx = canvas.getContext("2d");
            if (!ctx) return;
            ctx.drawImage(camVideo, 0, 0, w, h);
            canvas.toBlob(blob => {
                if (!blob) return;
                stopBpTracks();
                openBpPreviewShot(blob, "bp-round-camera.jpg", "image/jpeg", `${w}×${h}`, false);
            }, "image/jpeg", 0.92);
        });

        camRetakeBtns.forEach(btn => {
            btn.addEventListener("click", () => {
                const wasNative = Boolean(bpPendingShot && bpPendingShot.fromNative);
                clearBpPendingShot();
                if (wasNative && !navigator.mediaDevices?.getUserMedia && nativeCamInput) {
                    closeBpCam();
                    nativeCamInput.click();
                    return;
                }
                openBpCam();
            });
        });

        camConfirmBtn?.addEventListener("click", () => {
            if (!bpPendingShot) return;
            const { blob, name, mime } = bpPendingShot;
            closeBpCam();
            submitBpFile(blob, name, mime);
        });

        if (dropzone) {
            dropzone.addEventListener("click", () => {
                if (!bpSubmitting && fileInput) fileInput.click();
            });
            ["dragenter", "dragover"].forEach(evt => {
                dropzone.addEventListener(evt, e => {
                    e.preventDefault();
                    if (!bpSubmitting) dropzone.classList.add("is-dragover");
                });
            });
            ["dragleave", "dragend"].forEach(evt => {
                dropzone.addEventListener(evt, () => dropzone.classList.remove("is-dragover"));
            });
            dropzone.addEventListener("drop", e => {
                e.preventDefault();
                dropzone.classList.remove("is-dragover");
                if (bpSubmitting) return;
                const f = e.dataTransfer?.files?.[0];
                if (f) submitBpFile(f);
            });
        }

        document.addEventListener("keydown", ev => {
            if (camModal && !camModal.hidden && ev.key === "Escape") {
                ev.preventDefault();
                closeBpCam();
            }
        });
    }

    // B. Split Division Review Screen Controller ([data-bp-review-root])
    const bpReviewRoot = document.querySelector("[data-bp-review-root]");
    if (bpReviewRoot) {
        const reviewForm = bpReviewRoot.querySelector("[data-bp-review-form]");
        const actionInput = bpReviewRoot.querySelector("[data-bp-action-input]");
        const divIdInput = bpReviewRoot.querySelector("[data-bp-div-id-input]");
        const markInput = bpReviewRoot.querySelector("[data-bp-mark-input]");
        const commitBtn = bpReviewRoot.querySelector("[data-bp-commit-btn]");
        const newRowTpl = document.querySelector("#bp-new-row-template");

        let employeesList = [];
        try {
            employeesList = JSON.parse(reviewForm?.getAttribute("data-employees-json") || "[]");
        } catch {
            employeesList = [];
        }

        // B1. Inline Zoomable Original Sheet Canvas (Canvas 2D — zero element.style!)
        const origStage = bpReviewRoot.querySelector("[data-bp-orig-stage]");
        const origCanvas = bpReviewRoot.querySelector("[data-bp-orig-canvas]");
        const origZoomLabel = bpReviewRoot.querySelector("[data-bp-zoom-label]");
        const spotBadge = bpReviewRoot.querySelector("[data-bp-spot-badge]");
        let renderOrigCanvas = () => {};
        let setRowSpotlight = () => {};

        if (origStage && origCanvas) {
            const origCtx = origCanvas.getContext("2d");
            const origSrc = origStage.getAttribute("data-bp-orig-src") || "";
            let origImg = null;
            let oZoom = 1;
            let oPanX = 0;
            let oPanY = 0;
            let oDragging = false;
            let oDragStart = null;
            let spotYNorm = null;

            const clampOz = z => Math.max(0.6, Math.min(4.0, Math.round(z * 100) / 100));
            const syncOzLabel = () => {
                if (origZoomLabel) origZoomLabel.textContent = `${Math.round(oZoom * 100)}%`;
            };

            setRowSpotlight = (yNormVal, labelText) => {
                if (typeof yNormVal !== "number" || !Number.isFinite(yNormVal) || yNormVal <= 0 || yNormVal >= 1) {
                    spotYNorm = null;
                    if (spotBadge) {
                        spotBadge.hidden = true;
                        spotBadge.textContent = "";
                    }
                    renderOrigCanvas();
                    return;
                }
                spotYNorm = yNormVal;
                if (spotBadge) {
                    spotBadge.textContent = labelText ? `Line: ${labelText}` : "Row spotlight";
                    spotBadge.hidden = false;
                }
                // If zoomed in, gently center vertically on the focused paper line
                if (origImg && origImg.naturalHeight > 0 && oZoom > 1.05) {
                    const rect = origStage.getBoundingClientRect();
                    if (rect.width > 20 && rect.height > 20) {
                        const pad = 22;
                        const fitScale = Math.min((rect.width - pad) / origImg.naturalWidth, (rect.height - pad) / origImg.naturalHeight);
                        const scale = fitScale * oZoom;
                        const imgYOffset = (yNormVal - 0.5) * origImg.naturalHeight;
                        oPanY = Math.round(-imgYOffset * scale);
                    }
                }
                renderOrigCanvas();
            };

            renderOrigCanvas = () => {
                if (!origCtx) return;
                const rect = origStage.getBoundingClientRect();
                if (rect.width < 20 || rect.height < 20) return;
                const cssW = Math.round(rect.width);
                const cssH = Math.round(rect.height);
                const dpr = Math.min(window.devicePixelRatio || 1, 2);
                const tW = Math.round(cssW * dpr);
                const tH = Math.round(cssH * dpr);
                if (origCanvas.width !== tW || origCanvas.height !== tH) {
                    origCanvas.width = tW;
                    origCanvas.height = tH;
                }
                origCtx.save();
                origCtx.setTransform(dpr, 0, 0, dpr, 0, 0);
                origCtx.fillStyle = "#13171e";
                origCtx.fillRect(0, 0, cssW, cssH);

                if (origImg && origImg.naturalWidth > 0) {
                    const pad = 22;
                    const fitScale = Math.min((cssW - pad) / origImg.naturalWidth, (cssH - pad) / origImg.naturalHeight);
                    const scale = fitScale * oZoom;
                    origCtx.translate(cssW / 2 + oPanX, cssH / 2 + oPanY);
                    origCtx.scale(scale, scale);
                    origCtx.shadowColor = "rgba(0, 0, 0, 0.45)";
                    origCtx.shadowBlur = 24;
                    origCtx.shadowOffsetY = 8;
                    origCtx.drawImage(origImg, -origImg.naturalWidth / 2, -origImg.naturalHeight / 2);

                    // Draw translucent Coral-Vermilion row spotlight band directly over the focused paper row
                    if (spotYNorm !== null) {
                        origCtx.shadowColor = "transparent";
                        origCtx.shadowBlur = 0;
                        origCtx.shadowOffsetY = 0;
                        const imgW = origImg.naturalWidth;
                        const imgH = origImg.naturalHeight;
                        const bandH = Math.max(36, Math.round(imgH * 0.046));
                        const yCenter = (spotYNorm - 0.5) * imgH;
                        const yTop = yCenter - bandH / 2;

                        origCtx.fillStyle = "rgba(242, 68, 29, 0.14)";
                        origCtx.fillRect(-imgW / 2, yTop, imgW, bandH);

                        origCtx.fillStyle = "#f2441d";
                        origCtx.fillRect(-imgW / 2, yTop, Math.max(8, imgW * 0.008), bandH);

                        origCtx.strokeStyle = "rgba(242, 68, 29, 0.72)";
                        origCtx.lineWidth = Math.max(2, 1.8 / Math.max(scale, 0.2));
                        origCtx.beginPath();
                        origCtx.moveTo(-imgW / 2, yTop);
                        origCtx.lineTo(imgW / 2, yTop);
                        origCtx.moveTo(-imgW / 2, yTop + bandH);
                        origCtx.lineTo(imgW / 2, yTop + bandH);
                        origCtx.stroke();
                    }
                } else {
                    origCtx.fillStyle = "rgba(255, 255, 255, 0.72)";
                    origCtx.font = "600 13px system-ui, -apple-system, sans-serif";
                    origCtx.textAlign = "center";
                    origCtx.fillText("Loading original BP sheet…", cssW / 2, cssH / 2);
                }
                origCtx.restore();
            };

            if (origSrc) {
                const img = new Image();
                img.onload = () => {
                    origImg = img;
                    renderOrigCanvas();
                };
                img.src = origSrc;
            }

            bpReviewRoot.querySelectorAll("[data-bp-zoom]").forEach(btn => {
                btn.addEventListener("click", () => {
                    const act = btn.getAttribute("data-bp-zoom");
                    if (act === "in") {
                        oZoom = clampOz(oZoom + 0.35);
                    } else if (act === "out") {
                        oZoom = clampOz(oZoom - 0.35);
                        if (oZoom <= 1) { oPanX = 0; oPanY = 0; }
                    } else {
                        oZoom = 1;
                        oPanX = 0;
                        oPanY = 0;
                        setRowSpotlight(null, "");
                    }
                    syncOzLabel();
                    renderOrigCanvas();
                });
            });

            origStage.addEventListener("wheel", ev => {
                ev.preventDefault();
                oZoom = clampOz(oZoom + (ev.deltaY < 0 ? 0.2 : -0.2));
                if (oZoom <= 1) { oPanX = 0; oPanY = 0; }
                syncOzLabel();
                renderOrigCanvas();
            }, { passive: false });

            origStage.addEventListener("pointerdown", ev => {
                origStage.setPointerCapture?.(ev.pointerId);
                oDragging = true;
                oDragStart = { x: ev.clientX - oPanX, y: ev.clientY - oPanY };
            });
            origStage.addEventListener("pointermove", ev => {
                if (!oDragging || !oDragStart) return;
                oPanX = ev.clientX - oDragStart.x;
                oPanY = ev.clientY - oDragStart.y;
                renderOrigCanvas();
            });
            const stopOrigDrag = () => { oDragging = false; oDragStart = null; };
            origStage.addEventListener("pointerup", stopOrigDrag);
            origStage.addEventListener("pointercancel", stopOrigDrag);
            origStage.addEventListener("dblclick", () => {
                oZoom = oZoom > 1.3 ? 1 : 2.1;
                if (oZoom === 1) { oPanX = 0; oPanY = 0; }
                syncOzLabel();
                renderOrigCanvas();
            });
            window.addEventListener("resize", () => renderOrigCanvas());
            window.requestAnimationFrame(renderOrigCanvas);
        }

        // B2. Mobile Original / Review Tab Switcher (preserves all edits in DOM)
        const paneTabs = Array.from(bpReviewRoot.querySelectorAll("[data-bp-pane-tab]"));
        const panes = Array.from(bpReviewRoot.querySelectorAll("[data-bp-pane]"));
        paneTabs.forEach(tab => {
            tab.addEventListener("click", () => {
                const target = tab.getAttribute("data-bp-pane-tab") || "review";
                paneTabs.forEach(t => {
                    const on = t === tab;
                    t.classList.toggle("is-active", on);
                    t.setAttribute("aria-selected", on ? "true" : "false");
                });
                panes.forEach(p => {
                    p.classList.toggle("is-pane-hidden", p.getAttribute("data-bp-pane") !== target);
                });
                if (target === "original") {
                    window.requestAnimationFrame(renderOrigCanvas);
                }
            });
        });

        // B3. Live Readiness Counter Engine, All/Flagged Filter, Inline Undo & Reopen-on-Edit
        const topReadyOut = bpReviewRoot.querySelector("[data-bp-top-ready]");
        const topFlaggedOut = bpReviewRoot.querySelector("[data-bp-top-flagged]");
        const topFlaggedChip = bpReviewRoot.querySelector("[data-bp-top-flagged-chip]");
        const filterCountOut = bpReviewRoot.querySelector("[data-bp-filter-count]");
        const filterBtns = Array.from(bpReviewRoot.querySelectorAll("[data-bp-filter]"));
        const jumpBtn = bpReviewRoot.querySelector("[data-bp-jump-flagged]");
        const undoToast = bpReviewRoot.querySelector("[data-bp-undo-toast]");
        const undoText = bpReviewRoot.querySelector("[data-bp-undo-text]");
        const undoBtn = bpReviewRoot.querySelector("[data-bp-undo-btn]");
        let activeFilterMode = "all";
        let undoTimer = 0;
        let lastExcludedRow = null;

        function computeRowClientIssues(row) {
            if (!row || row.classList.contains("is-excluded") || row.classList.contains("is-saved")) {
                return [];
            }
            const issues = [];
            const empIdVal = (row.querySelector("[data-bp-emp-id]")?.value || "").trim();
            if (!empIdVal || Number(empIdVal) < 1) {
                issues.push("Match employee from roster");
            }
            const sRaw = (row.querySelector('[data-bp-num="sys"]')?.value || "").trim();
            const dRaw = (row.querySelector('[data-bp-num="dia"]')?.value || "").trim();
            const sv = sRaw !== "" ? Number(sRaw) : NaN;
            const dv = dRaw !== "" ? Number(dRaw) : NaN;
            if (!Number.isFinite(sv) || !Number.isFinite(dv) || sv < 60 || sv > 260 || dv < 35 || dv > 160) {
                issues.push("Complete systolic & diastolic BP");
            } else if (sv <= dv) {
                issues.push("Systolic must be greater than diastolic");
            }
            const repeatBox = row.querySelector('.bpr-repeat-guard input[type="checkbox"]');
            if (repeatBox && !repeatBox.checked) {
                issues.push("Confirm Record repeat or exclude");
            }
            return issues;
        }

        function applyRowFilter() {
            bpReviewRoot.querySelectorAll("[data-bp-div-card]").forEach(card => {
                const rows = Array.from(card.querySelectorAll(".bpr-row"));
                let shownCount = 0;
                rows.forEach(r => {
                    const hide = activeFilterMode === "flagged" && !r.classList.contains("is-flagged");
                    r.classList.toggle("is-filter-hidden", hide);
                    if (!hide) shownCount++;
                });
                const emptyNote = card.querySelector("[data-bp-div-filter-empty]");
                if (emptyNote) {
                    emptyNote.hidden = !(activeFilterMode === "flagged" && rows.length > 0 && shownCount === 0);
                }
            });
        }

        function syncRoundReadiness() {
            let grandReady = 0;
            let grandFlagged = 0;

            bpReviewRoot.querySelectorAll("[data-bp-div-card]").forEach(card => {
                const isSavedDiv = card.getAttribute("data-div-state") === "saved";
                const offSel = card.querySelector("[data-bp-div-office]");
                const dtInp = card.querySelector("[data-bp-div-date]");
                const hasOff = offSel ? offSel.value.trim() !== "" : true;
                const hasDt = dtInp ? /^\d{4}-\d{2}-\d{2}$/.test(dtInp.value.trim()) : true;
                const divHdrFlags = (hasOff ? 0 : 1) + (hasDt ? 0 : 1);

                let dReady = 0;
                let dFlag = 0;
                let dIncl = 0;
                card.querySelectorAll(".bpr-row").forEach(row => {
                    const isExcl = row.classList.contains("is-excluded");
                    const isSavedRow = row.classList.contains("is-saved");
                    if (isExcl) return;
                    dIncl++;
                    if (isSavedRow) {
                        dReady++;
                        return;
                    }
                    const issues = computeRowClientIssues(row);
                    const wasFlagged = row.classList.contains("is-flagged");
                    const isNowFlag = issues.length > 0;
                    row.classList.toggle("is-flagged", isNowFlag);
                    if (isNowFlag) {
                        row.setAttribute("data-bp-flagged", "1");
                    } else {
                        row.removeAttribute("data-bp-flagged");
                    }
                    const flagPill = row.querySelector("[data-bp-row-flag-pill]");
                    const resPill = row.querySelector("[data-bp-row-resolved-pill]");
                    const issueP = row.querySelector("[data-bp-row-issue]");
                    if (flagPill) flagPill.hidden = !isNowFlag;
                    if (resPill) resPill.hidden = isNowFlag || (!wasFlagged && resPill.hidden);
                    if (issueP) {
                        if (isNowFlag) {
                            if (!issueP.textContent.trim() || !wasFlagged) {
                                issueP.textContent = issues.join(" · ");
                            }
                            issueP.hidden = false;
                        } else {
                            issueP.hidden = true;
                        }
                    }
                    if (isNowFlag) dFlag++;
                    else dReady++;
                });

                const outReady = card.querySelector("[data-bp-div-ready]");
                const outFlag = card.querySelector("[data-bp-div-flagged]");
                const outFlagLbl = card.querySelector("[data-bp-div-flagged-lbl]");
                const warnSeg = card.querySelector("[data-bp-div-warn-seg]");
                if (outReady) outReady.textContent = String(dReady);
                if (outFlag) outFlag.textContent = String(dFlag);
                if (outFlagLbl) outFlagLbl.textContent = dFlag === 1 ? "needs review" : "need review";
                if (warnSeg) {
                    warnSeg.classList.toggle("is-warn-txt", dFlag > 0);
                    const dot = warnSeg.querySelector(".bpr-dot");
                    if (dot) {
                        dot.classList.toggle("is-coral", dFlag > 0);
                        dot.classList.toggle("is-muted", dFlag === 0);
                    }
                }
                if (!isSavedDiv) {
                    const revBtn = card.querySelector('[data-bp-review-btn][data-mark="1"]');
                    if (revBtn) {
                        revBtn.classList.toggle("is-ready-to-confirm", dIncl > 0 && dFlag === 0 && divHdrFlags === 0);
                    }
                }

                grandReady += dReady;
                grandFlagged += dFlag + (isSavedDiv ? 0 : divHdrFlags);
            });

            if (topReadyOut) topReadyOut.textContent = String(grandReady);
            if (topFlaggedOut) topFlaggedOut.textContent = String(grandFlagged);
            if (filterCountOut) filterCountOut.textContent = String(grandFlagged);
            if (topFlaggedChip) {
                topFlaggedChip.classList.toggle("is-warn", grandFlagged > 0);
                topFlaggedChip.classList.toggle("is-clear", grandFlagged === 0);
                const dot = topFlaggedChip.querySelector(".bpr-dot");
                if (dot) {
                    dot.classList.toggle("is-coral", grandFlagged > 0);
                    dot.classList.toggle("is-muted", grandFlagged === 0);
                }
            }
            if (jumpBtn) jumpBtn.hidden = grandFlagged < 1;
            applyRowFilter();
        }

        filterBtns.forEach(btn => {
            btn.addEventListener("click", () => {
                activeFilterMode = btn.getAttribute("data-bp-filter") || "all";
                filterBtns.forEach(b => {
                    const on = b === btn;
                    b.classList.toggle("is-active", on);
                    b.setAttribute("aria-pressed", on ? "true" : "false");
                });
                applyRowFilter();
            });
        });

        function showExcludeUndo(row) {
            if (!undoToast || !undoText) return;
            lastExcludedRow = row;
            const lbl = row.getAttribute("data-bp-paper-label") || "Row";
            undoText.textContent = `Excluded “${lbl}”.`;
            undoToast.hidden = false;
            window.clearTimeout(undoTimer);
            undoTimer = window.setTimeout(() => {
                undoToast.hidden = true;
                lastExcludedRow = null;
            }, 6500);
        }

        undoBtn?.addEventListener("click", () => {
            if (!lastExcludedRow) return;
            const row = lastExcludedRow;
            lastExcludedRow = null;
            window.clearTimeout(undoTimer);
            if (undoToast) undoToast.hidden = true;
            const exclBtn = row.querySelector("[data-bp-toggle-excl]");
            if (exclBtn && row.classList.contains("is-excluded")) {
                exclBtn.click();
            }
        });

        function focusRowSpotlight(row) {
            bpReviewRoot.querySelectorAll(".bpr-row.is-active-focus").forEach(r => r.classList.remove("is-active-focus"));
            if (!row) return;
            row.classList.add("is-active-focus");
            const pg = Number(row.getAttribute("data-bp-page") || "1");
            const yAttr = row.getAttribute("data-bp-y");
            const lbl = row.getAttribute("data-bp-paper-label") || "";
            if (pg === 1 && yAttr) {
                setRowSpotlight(Number(yAttr), lbl);
            } else {
                setRowSpotlight(null, "");
            }
        }

        function syncCommitBtn() {
            if (!commitBtn) return;
            const revCount = bpReviewRoot.querySelectorAll('[data-bp-div-card][data-div-state="reviewed"]').length;
            commitBtn.disabled = revCount < 1;
            const span = commitBtn.querySelector("span") || commitBtn;
            span.textContent = revCount > 0
                ? `Save reviewed readings (${revCount} ${revCount === 1 ? "division" : "divisions"})`
                : "Save reviewed readings";
        }

        function markDivisionDirty(card) {
            if (!card || card.getAttribute("data-div-state") !== "reviewed") return;
            card.setAttribute("data-div-state", "draft");
            card.classList.remove("is-state-reviewed");
            card.classList.add("is-state-draft");
            const pill = card.querySelector("[data-bp-div-pill]");
            if (pill) {
                pill.classList.remove("is-reviewed");
                pill.classList.add("is-draft");
                pill.textContent = "Draft · edited (re-confirm)";
            }
            const revBtn = card.querySelector("[data-bp-review-btn]");
            if (revBtn) {
                revBtn.setAttribute("data-mark", "1");
                revBtn.classList.remove("bpr-soft-btn");
                revBtn.classList.add("bpr-confirm-btn");
                revBtn.textContent = "Mark division reviewed";
            }
            syncCommitBtn();
        }

        // B4. Searchable Employee Picker ([data-bp-emp-picker])
        function wireEmployeePicker(picker) {
            if (!picker || picker.dataset.bpWired === "1") return;
            picker.dataset.bpWired = "1";
            const hiddenId = picker.querySelector("[data-bp-emp-id]");
            const input = picker.querySelector("[data-bp-emp-input]");
            const menu = picker.querySelector("[data-bp-emp-menu]");
            if (!hiddenId || !input || !menu || input.disabled) return;

            let matches = [];
            let activeIdx = -1;

            function currentCardOffice() {
                const card = picker.closest("[data-bp-div-card]");
                const sel = card ? card.querySelector("[data-bp-div-office]") : null;
                return (sel ? sel.value : (picker.getAttribute("data-preferred-office") || "")).trim().toLowerCase();
            }

            function closeMenu() {
                menu.hidden = true;
                activeIdx = -1;
            }

            function selectEmp(emp) {
                hiddenId.value = String(emp.id);
                input.value = `${emp.name} (${emp.no})`;
                input.classList.remove("is-needs-input");
                closeMenu();
                const row = picker.closest(".bpr-row");
                const candBar = row ? row.querySelector("[data-bp-cand-bar]") : null;
                if (candBar) candBar.hidden = true;
                const matchNote = row ? row.querySelector("[data-bp-match-note]") : null;
                if (matchNote) matchNote.hidden = true;
                markDivisionDirty(picker.closest("[data-bp-div-card]"));
                syncRoundReadiness();
                const sysInp = row ? row.querySelector('[data-bp-num="sys"]') : null;
                if (sysInp && sysInp.value.trim() === "") {
                    sysInp.focus();
                }
            }

            function renderMenu() {
                const q = input.value.trim().toLowerCase();
                const tokens = q ? q.split(/\s+/).filter(Boolean) : [];
                const prefOffice = currentCardOffice();

                const scored = [];
                for (const emp of employeesList) {
                    const hay = `${emp.name} ${emp.no} ${emp.office}`.toLowerCase();
                    if (tokens.length && !tokens.every(t => hay.includes(t))) continue;
                    const sameOffice = prefOffice !== "" && emp.office.toLowerCase() === prefOffice;
                    let score = sameOffice ? 100 : 0;
                    if (q && emp.no.toLowerCase() === q) score += 200;
                    if (q && emp.name.toLowerCase().startsWith(q)) score += 60;
                    scored.push({ emp, score, sameOffice });
                }
                scored.sort((a, b) => (b.score - a.score) || a.emp.name.localeCompare(b.emp.name));
                matches = scored.slice(0, 12);
                activeIdx = matches.length ? 0 : -1;

                menu.replaceChildren();
                if (!matches.length) {
                    const empty = document.createElement("div");
                    empty.className = "bpr-emp-empty";
                    empty.textContent = "No matching employee in roster.";
                    menu.append(empty);
                } else {
                    matches.forEach((item, idx) => {
                        const btn = document.createElement("button");
                        btn.type = "button";
                        btn.className = "bpr-emp-opt" + (idx === activeIdx ? " is-active" : "");
                        const title = document.createElement("strong");
                        title.textContent = item.emp.name;
                        const meta = document.createElement("small");
                        meta.textContent = `${item.emp.no} · ${item.emp.office}`;
                        btn.append(title, meta);
                        btn.addEventListener("mousedown", ev => {
                            ev.preventDefault();
                            selectEmp(item.emp);
                        });
                        menu.append(btn);
                    });
                }
                menu.hidden = false;
            }

            function syncHighlight() {
                const opts = Array.from(menu.querySelectorAll(".bpr-emp-opt"));
                opts.forEach((el, idx) => el.classList.toggle("is-active", idx === activeIdx));
                if (opts[activeIdx]) opts[activeIdx].scrollIntoView({ block: "nearest" });
            }

            input.addEventListener("focus", () => {
                input.select();
                renderMenu();
            });
            input.addEventListener("input", () => {
                if (input.value.trim() === "") {
                    hiddenId.value = "";
                    input.classList.add("is-needs-input");
                    markDivisionDirty(picker.closest("[data-bp-div-card]"));
                    syncRoundReadiness();
                }
                renderMenu();
            });
            input.addEventListener("keydown", ev => {
                if (menu.hidden) {
                    if (ev.key === "ArrowDown") renderMenu();
                    return;
                }
                if (ev.key === "ArrowDown") {
                    ev.preventDefault();
                    if (matches.length) {
                        activeIdx = (activeIdx + 1) % matches.length;
                        syncHighlight();
                    }
                } else if (ev.key === "ArrowUp") {
                    ev.preventDefault();
                    if (matches.length) {
                        activeIdx = (activeIdx - 1 + matches.length) % matches.length;
                        syncHighlight();
                    }
                } else if (ev.key === "Enter") {
                    if (activeIdx >= 0 && matches[activeIdx]) {
                        ev.preventDefault();
                        selectEmp(matches[activeIdx].emp);
                    }
                } else if (ev.key === "Escape") {
                    closeMenu();
                }
            });
            input.addEventListener("blur", () => {
                window.setTimeout(closeMenu, 140);
            });
        }

        // B5. Numeric BP Input, Quick-Pick Candidate Chips, Row Spotlight & Fast Keyboard Nav
        function wireBpRow(row) {
            if (!row || row.dataset.bpRowWired === "1") return;
            row.dataset.bpRowWired = "1";
            const picker = row.querySelector("[data-bp-emp-picker]");
            if (picker) wireEmployeePicker(picker);

            // Row-to-Scan Spotlight on click or focus anywhere in this row
            row.addEventListener("focusin", () => focusRowSpotlight(row));
            row.addEventListener("click", () => focusRowSpotlight(row));

            // 1-Tap Quick-Pick Candidate Chips for ambiguous / ID-conflict / near-match rows
            row.querySelectorAll("[data-bp-quick-pick]").forEach(chip => {
                chip.addEventListener("click", ev => {
                    ev.stopPropagation();
                    const empId = chip.getAttribute("data-emp-id") || "";
                    const empLabel = chip.getAttribute("data-emp-label") || "";
                    const hiddenId = row.querySelector("[data-bp-emp-id]");
                    const empInput = row.querySelector("[data-bp-emp-input]");
                    if (hiddenId && empId) hiddenId.value = empId;
                    if (empInput && empLabel) {
                        empInput.value = empLabel;
                        empInput.classList.remove("is-needs-input");
                    }
                    const candBar = row.querySelector("[data-bp-cand-bar]");
                    if (candBar) candBar.hidden = true;
                    const matchNote = row.querySelector("[data-bp-match-note]");
                    if (matchNote) matchNote.hidden = true;
                    markDivisionDirty(row.closest("[data-bp-div-card]"));
                    syncRoundReadiness();
                    focusRowSpotlight(row);
                    const sysInp = row.querySelector('[data-bp-num="sys"]');
                    if (sysInp && !sysInp.disabled && sysInp.value.trim() === "") {
                        sysInp.focus();
                    }
                });
            });

            const numInputs = Array.from(row.querySelectorAll("[data-bp-num]"));
            const syncCapsuleTone = () => {
                const cap = row.querySelector("[data-bp-capsule]");
                if (!cap) return;
                const sInp = row.querySelector('[data-bp-num="sys"]');
                const dInp = row.querySelector('[data-bp-num="dia"]');
                const sv = sInp && sInp.value.trim() !== "" ? Number(sInp.value) : NaN;
                const dv = dInp && dInp.value.trim() !== "" ? Number(dInp.value) : NaN;
                cap.classList.remove("is-norm", "is-elev", "is-high", "is-blank");
                if (!Number.isFinite(sv) || !Number.isFinite(dv)) {
                    cap.classList.add("is-blank");
                } else if (sv >= 140 || dv >= 90) {
                    cap.classList.add("is-high");
                } else if (sv >= 120 || dv >= 80) {
                    cap.classList.add("is-elev");
                } else {
                    cap.classList.add("is-norm");
                }
            };
            numInputs.forEach(inp => {
                inp.addEventListener("input", () => {
                    const clean = inp.value.replace(/\D+/g, "").slice(0, 3);
                    if (inp.value !== clean) inp.value = clean;
                    const box = inp.closest(".bpr-bp-cell");
                    if (box) box.classList.toggle("is-blank", clean === "");
                    syncCapsuleTone();
                    markDivisionDirty(row.closest("[data-bp-div-card]"));
                    syncRoundReadiness();
                });
                inp.addEventListener("keydown", ev => {
                    if (ev.key !== "Enter") return;
                    ev.preventDefault();
                    const role = inp.getAttribute("data-bp-num");
                    if (role === "sys") {
                        const dia = row.querySelector('[data-bp-num="dia"]');
                        if (dia && !dia.disabled) {
                            dia.focus();
                            dia.select();
                        }
                    } else if (role === "dia") {
                        const allRows = Array.from(bpReviewRoot.querySelectorAll(".bpr-row:not(.is-excluded):not(.is-saved)"));
                        const idx = allRows.indexOf(row);
                        const nextRow = idx >= 0 ? allRows[idx + 1] : null;
                        if (nextRow) {
                            const nextEmpId = nextRow.querySelector("[data-bp-emp-id]");
                            const nextEmpInp = nextRow.querySelector("[data-bp-emp-input]");
                            const nextSys = nextRow.querySelector('[data-bp-num="sys"]');
                            if (nextEmpId && !nextEmpId.value && nextEmpInp && !nextEmpInp.disabled) {
                                nextEmpInp.focus();
                            } else if (nextSys && !nextSys.disabled) {
                                nextSys.focus();
                                nextSys.select();
                            }
                        }
                    }
                });
            });

            row.querySelectorAll('input[type="time"], input[type="checkbox"], input[placeholder="bpm"]').forEach(inp => {
                inp.addEventListener("change", () => {
                    markDivisionDirty(row.closest("[data-bp-div-card]"));
                    syncRoundReadiness();
                });
                inp.addEventListener("input", () => {
                    markDivisionDirty(row.closest("[data-bp-div-card]"));
                    syncRoundReadiness();
                });
            });

            const exclBtn = row.querySelector("[data-bp-toggle-excl]");
            const exclInput = row.querySelector("[data-bp-excl-input]");
            if (exclBtn && exclInput) {
                exclBtn.addEventListener("click", () => {
                    const nowExcl = exclInput.value !== "1";
                    exclInput.value = nowExcl ? "1" : "0";
                    row.classList.toggle("is-excluded", nowExcl);
                    exclBtn.textContent = nowExcl ? "Restore row" : "Exclude";
                    if (nowExcl) {
                        row.removeAttribute("data-bp-flagged");
                        showExcludeUndo(row);
                    }
                    markDivisionDirty(row.closest("[data-bp-div-card]"));
                    syncRoundReadiness();
                });
            }

            const remBtn = row.querySelector("[data-bp-remove-new]");
            if (remBtn) {
                remBtn.addEventListener("click", () => {
                    const card = row.closest("[data-bp-div-card]");
                    row.remove();
                    markDivisionDirty(card);
                    syncRoundReadiness();
                });
            }
        }

        bpReviewRoot.querySelectorAll(".bpr-row").forEach(wireBpRow);

        // Division header edits also reopen a Reviewed division
        bpReviewRoot.querySelectorAll("[data-bp-div-office], [data-bp-div-date]").forEach(ctrl => {
            ctrl.addEventListener("change", () => {
                const lbl = ctrl.closest(".bpr-inline-lbl");
                if (lbl && ctrl.value.trim() !== "") {
                    lbl.classList.remove("is-flagged-field");
                    lbl.removeAttribute("data-bp-flagged");
                }
                markDivisionDirty(ctrl.closest("[data-bp-div-card]"));
                syncRoundReadiness();
            });
        });

        // B6. + Add Missed Row
        let newRowSeq = 0;
        bpReviewRoot.querySelectorAll("[data-bp-add-row]").forEach(btn => {
            btn.addEventListener("click", () => {
                if (!newRowTpl) return;
                const did = btn.getAttribute("data-bp-add-row") || "";
                const container = bpReviewRoot.querySelector(`[data-bp-div-rows="${CSS.escape(did)}"]`);
                if (!container) return;
                const frag = newRowTpl.content.cloneNode(true);
                const idx = ++newRowSeq;
                frag.querySelectorAll("[data-name-tpl]").forEach(el => {
                    const tpl = el.getAttribute("data-name-tpl") || "";
                    el.setAttribute("name", tpl.replace("__DIV__", did).replace("__IDX__", String(idx)));
                    el.removeAttribute("data-name-tpl");
                });
                container.append(frag);
                const addedRow = container.lastElementChild;
                if (addedRow) {
                    wireBpRow(addedRow);
                    markDivisionDirty(btn.closest("[data-bp-div-card]"));
                    if (activeFilterMode === "flagged") {
                        const allBtn = bpReviewRoot.querySelector('[data-bp-filter="all"]');
                        allBtn?.click();
                    }
                    syncRoundReadiness();
                    addedRow.querySelector("[data-bp-emp-input]")?.focus();
                }
            });
        });

        // B7. Jump to Next Flagged Row / Field (also spotlights exact line on Original scan!)
        let flaggedCursor = -1;
        if (jumpBtn) {
            jumpBtn.addEventListener("click", () => {
                const flaggedEls = Array.from(bpReviewRoot.querySelectorAll('[data-bp-flagged="1"]'))
                    .filter(el => !el.classList.contains("is-excluded"));
                if (!flaggedEls.length) return;
                // Ensure Review pane is visible on mobile
                const revTab = bpReviewRoot.querySelector('[data-bp-pane-tab="review"]');
                if (revTab && !revTab.classList.contains("is-active")) revTab.click();

                flaggedCursor = (flaggedCursor + 1) % flaggedEls.length;
                const target = flaggedEls[flaggedCursor];
                if (target.classList.contains("bpr-row")) {
                    focusRowSpotlight(target);
                }
                target.scrollIntoView({ behavior: "smooth", block: "center" });
                target.classList.remove("is-jump-flash");
                void target.offsetWidth;
                target.classList.add("is-jump-flash");
                const focusable = target.querySelector(".is-needs-input, .is-blank input, select, input:not([type=hidden])");
                if (focusable && !focusable.disabled) {
                    window.setTimeout(() => focusable.focus(), 220);
                }
            });
        }

        // B8. Form Action Triggers (single-submit locked)
        let bpFormLocked = false;
        function submitReviewAction(actionName, divId = "", markVal = "") {
            if (!reviewForm || !actionInput || bpFormLocked) return;
            bpFormLocked = true;
            actionInput.value = actionName;
            if (divIdInput) divIdInput.value = divId;
            if (markInput) markInput.value = markVal;
            reviewForm.querySelectorAll("button").forEach(b => { b.disabled = true; });
            reviewForm.submit();
        }

        bpReviewRoot.querySelector("[data-bp-save-draft-btn]")?.addEventListener("click", () => {
            submitReviewAction("bp_save_draft");
        });
        bpReviewRoot.querySelector("[data-bp-add-div-btn]")?.addEventListener("click", () => {
            submitReviewAction("bp_add_division");
        });
        bpReviewRoot.querySelectorAll("[data-bp-review-btn]").forEach(btn => {
            btn.addEventListener("click", () => {
                submitReviewAction(
                    "bp_toggle_review",
                    btn.getAttribute("data-div-id") || "",
                    btn.getAttribute("data-mark") || "1"
                );
            });
        });
        commitBtn?.addEventListener("click", () => {
            if (!commitBtn.disabled) {
                submitReviewAction("bp_save_reviewed");
            }
        });
    }

    // --- 32. Portal-Wide UX Controls: Dismissible Password Ribbon, Clinic Ctrl+K Quick-Jump & Unsaved-Changes Guard ---
    // 20A. Session-dismissible Temporary Password Ribbon (supports desktop & mobile pills)
    const pwRibbons = Array.from(document.querySelectorAll("[data-pw-ribbon]"));
    if (pwRibbons.length) {
        const PW_DISMISS_KEY = "deped_pw_ribbon_dismissed";
        try {
            if (window.sessionStorage && window.sessionStorage.getItem(PW_DISMISS_KEY) === "1") {
                pwRibbons.forEach(el => { el.hidden = true; });
            }
        } catch {}
        pwRibbons.forEach(ribbon => {
            ribbon.querySelector("[data-dismiss-pw-ribbon]")?.addEventListener("click", () => {
                pwRibbons.forEach(el => { el.hidden = true; });
                try {
                    window.sessionStorage?.setItem(PW_DISMISS_KEY, "1");
                } catch {}
            });
        });
    }

    // Shared Display & Accessibility API populated by Section 20F so Ctrl+K & Alt+D can toggle live anywhere
    let portalDisplayApi = null;

    // 20B. Unified Raycast/Spotlight Command Palette & Global Keyboard Shortcuts (Ctrl+K / Cmd+K / G-chords / Alt+D)
    const qjModal = document.querySelector("[data-qj-modal]");
    if (qjModal) {
        const qjMode = qjModal.getAttribute("data-qj-mode") || "clinic";
        const qjEndpoint = qjModal.getAttribute("data-qj-endpoint") || "";
        const qjInput = qjModal.querySelector("[data-qj-input]");
        const qjClearBtn = qjModal.querySelector("[data-qj-clear]");
        const qjResults = qjModal.querySelector("[data-qj-results]");
        const qjToast = qjModal.querySelector("[data-qj-toast]");
        const qjTabs = Array.from(qjModal.querySelectorAll("[data-qj-tab]"));
        const qjOpenBtns = Array.from(document.querySelectorAll("[data-qj-open]"));
        const qjCloseBtns = Array.from(qjModal.querySelectorAll("[data-qj-close]"));
        const qjChordHud = document.querySelector("[data-qj-chord-hud]");

        const isMac = /Mac|iPhone|iPad|iPod/i.test(navigator.platform || navigator.userAgent || "");
        if (isMac) {
            document.querySelectorAll("[data-qj-kbd]").forEach(el => { el.textContent = "⌘ K"; });
        }

        let qjCommands = [];
        try {
            const raw = qjModal.getAttribute("data-qj-commands") || "[]";
            const parsed = JSON.parse(raw);
            if (Array.isArray(parsed)) qjCommands = parsed;
        } catch {
            qjCommands = [];
        }

        const QJ_GROUP_TITLES = {
            clinical: "Clinical Workflows",
            diagnostics: "Diagnostics & Panels",
            exports: "Reports & Exports",
            actions: "Quick Actions",
            records: "My Health Records",
            directory: "ICT Account Directory",
            display: "Workspace & Display",
        };

        const QJ_ICON_PATHS = {
            health: "M3 10h3.5l2.2-5 3.3 10 2.2-5H19",
            upload: "M12 15V4m0 0-4 4m4-4 4 4M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2",
            report: "M7 3h7l5 5v11a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2zm6 1v5h5M8 13h8M8 17h5",
            clock: "M12 7v5l3 2m6-2a9 9 0 1 1-18 0 9 9 0 0 1 18 0z",
            message: "M20 11a7 7 0 0 1-7 7H7l-4 3V11a7 7 0 0 1 7-7h3a7 7 0 0 1 7 7z",
            overview: "M4 4h7v7H4V4zm9 0h7v7h-7V4zM4 13h7v7H4v-7zm9 0h7v7h-7v-7z",
            users: "M16 19v-1a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v1m17 0v-1a4 4 0 0 0-3-3.85M12 7a3.5 3.5 0 1 1-7 0 3.5 3.5 0 0 1 7 0zm5.5 1a2.5 2.5 0 1 1 0-5",
            calendar: "M7 3v3m10-3v3M4 9h16M5 6h14a1 1 0 0 1 1 1v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a1 1 0 0 1 1-1z",
            visit: "M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2m-11 0h14a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2zm7 4v5m-2.5-2.5h5",
            chart: "M4 19h16M7 16v-5m5 5V6m5 10v-8",
            flask: "M9 3h6m-5 0v5.5L5.2 17a2 2 0 0 0 1.7 3h10.2a2 2 0 0 0 1.7-3L14 8.5V3",
            notes: "M5 5h14M5 10h14M5 15h9",
            ecg: "M2 12h4l2-6 3.5 12 2.5-8 1.5 2H22",
            xray: "M5 4h14a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1zm7 3v10m-4-7h8m-7 3.5h6",
            print: "M7 8V4h10v4M6 17H4a1 1 0 0 1-1-1v-6a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v6a1 1 0 0 1-1 1h-2M7 14h10v6H7v-6z",
            download: "M12 4v11m0 0-4-4m4 4 4-4M4 17v2a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-2",
            history: "M4 12a8 8 0 1 0 2.3-5.6L4 8.7M4 4v4.7h4.7M12 8v4l2.5 2.5",
            account: "M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm-7 8a7 7 0 0 1 14 0",
            shield: "M12 3l7 3v5c0 4.5-3 8.2-7 10-4-1.8-7-5.5-7-10V6l7-3z",
            eye: "M2 12s3.8-6 10-6 10 6 10 6-3.8 6-10 6-10-6-10-6zm10 2.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z",
            lock: "M7 11V8a5 5 0 0 1 10 0v3m-11 0h12a1 1 0 0 1 1 1v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7a1 1 0 0 1 1-1z",
        };

        let qjActiveTab = "all";
        let qjEmployees = [];
        let qjEmpLoading = false;
        let qjEmpLoadedOnce = false;
        let qjTimer = 0;
        let qjAbort = null;
        let qjLastFocus = null;
        let qjActiveIdx = 0;
        let qjToastTimer = 0;
        let qjChordTimer = 0;
        let qjChordActive = false;

        // Build exact 2-key 'g <key>' chord map strictly from this workspace's RBAC-filtered commands
        const qjGChords = new Map();
        qjCommands.forEach(cmd => {
            if (!cmd.chord) return;
            const norm = String(cmd.chord).trim().toLowerCase();
            if (norm.startsWith("g ") && norm.length === 3) {
                qjGChords.set(norm.charAt(2), cmd);
            }
        });

        function createSvgIcon(iconName) {
            const ns = "http://www.w3.org/2000/svg";
            const svg = document.createElementNS(ns, "svg");
            svg.setAttribute("viewBox", "0 0 24 24");
            svg.setAttribute("fill", "none");
            svg.setAttribute("stroke", "currentColor");
            svg.setAttribute("stroke-width", "1.9");
            svg.setAttribute("stroke-linecap", "round");
            svg.setAttribute("stroke-linejoin", "round");
            svg.setAttribute("aria-hidden", "true");
            const path = document.createElementNS(ns, "path");
            path.setAttribute("d", QJ_ICON_PATHS[iconName] || QJ_ICON_PATHS.overview);
            svg.appendChild(path);
            return svg;
        }

        function formatChordKeys(chord) {
            if (!chord) return [];
            const raw = String(chord).trim();
            if (raw.toLowerCase() === "alt+d") {
                return isMac ? ["⌥", "D"] : ["Alt", "D"];
            }
            return raw.toUpperCase().split(/\s+/);
        }

        function showQjToast(msg) {
            if (!qjToast) return;
            qjToast.textContent = msg;
            qjToast.hidden = false;
            window.clearTimeout(qjToastTimer);
            qjToastTimer = window.setTimeout(() => { qjToast.hidden = true; }, 2200);
        }

        function showChordHud(title, items, durationMs = 1800) {
            if (!qjChordHud) return;
            qjChordHud.replaceChildren();
            const head = document.createElement("span");
            head.className = "qj-hud-title";
            head.textContent = title;
            qjChordHud.append(head);
            if (items && items.length) {
                const strip = document.createElement("span");
                strip.className = "qj-hud-keys";
                items.forEach(([keyLabel, text]) => {
                    const chip = document.createElement("span");
                    chip.className = "qj-hud-chip";
                    const kbd = document.createElement("kbd");
                    kbd.textContent = keyLabel;
                    const lbl = document.createElement("span");
                    lbl.textContent = text;
                    chip.append(kbd, lbl);
                    strip.append(chip);
                });
                qjChordHud.append(strip);
            }
            qjChordHud.hidden = false;
            window.clearTimeout(qjChordTimer);
            qjChordTimer = window.setTimeout(() => {
                qjChordActive = false;
                qjChordHud.hidden = true;
            }, durationMs);
        }

        function hideChordHud() {
            qjChordActive = false;
            window.clearTimeout(qjChordTimer);
            if (qjChordHud) qjChordHud.hidden = true;
        }

        function getLiveStateBadge(cmd) {
            if (!cmd.state || !portalDisplayApi) return null;
            const st = portalDisplayApi.getState();
            if (cmd.state === "theme") {
                return { text: st.isDark ? "Dark" : "Light", tone: st.isDark ? "blue" : "neutral" };
            }
            if (cmd.state === "hc") {
                return { text: st.hc ? "On" : "Off", tone: st.hc ? "ok" : "neutral" };
            }
            if (cmd.state === "cb") {
                return { text: st.cb ? "On" : "Off", tone: st.cb ? "ok" : "neutral" };
            }
            if (cmd.state === "font") {
                return { text: st.fontLabel, tone: "neutral" };
            }
            return null;
        }

        function executeCommand(cmd) {
            if (!cmd) return;
            if (cmd.href) {
                closeQj();
                window.location.assign(cmd.href);
                return;
            }
            if (cmd.action === "switch_workspace") {
                const wsForm = document.querySelector(".workspace-switch-form");
                if (wsForm) {
                    closeQj();
                    wsForm.requestSubmit ? wsForm.requestSubmit() : wsForm.submit();
                }
                return;
            }
            if (!portalDisplayApi) return;
            let feedback = "";
            if (cmd.action === "toggle_theme") {
                feedback = portalDisplayApi.toggleTheme();
            } else if (cmd.action === "toggle_hc") {
                feedback = portalDisplayApi.toggleHc();
            } else if (cmd.action === "toggle_cb") {
                feedback = portalDisplayApi.toggleCb();
            } else if (cmd.action === "font_up") {
                feedback = portalDisplayApi.stepFont(1);
            } else if (cmd.action === "font_down") {
                feedback = portalDisplayApi.stepFont(-1);
            }
            if (feedback) {
                if (!qjModal.hidden) {
                    showQjToast(feedback);
                    renderPalette();
                } else {
                    showChordHud(feedback, [], 1500);
                }
            }
        }

        function scoreCommand(cmd, tokens) {
            if (!tokens.length) return 1;
            const label = (cmd.label || "").toLowerCase();
            const sub = (cmd.sub || "").toLowerCase();
            const keys = (cmd.keys || "").toLowerCase();
            const chord = (cmd.chord || "").toLowerCase();
            const haystack = `${label} ${sub} ${keys} ${chord}`;
            let score = 0;
            for (const tok of tokens) {
                if (!haystack.includes(tok)) return 0;
                if (label.startsWith(tok)) score += 6;
                else if (label.includes(tok)) score += 4;
                else if (keys.includes(tok)) score += 3;
                else score += 1;
            }
            return score;
        }

        function syncQjHighlight() {
            const rows = Array.from(qjResults?.querySelectorAll("[data-qj-item]") || []);
            if (!rows.length) {
                qjActiveIdx = -1;
                return;
            }
            if (qjActiveIdx < 0 || qjActiveIdx >= rows.length) qjActiveIdx = 0;
            rows.forEach((row, i) => {
                const active = i === qjActiveIdx;
                row.classList.toggle("is-active", active);
                row.setAttribute("aria-selected", active ? "true" : "false");
            });
            rows[qjActiveIdx]?.scrollIntoView({ block: "nearest" });
        }

        function appendGroupHeading(label, count) {
            const head = document.createElement("div");
            head.className = "qj-group-head";
            const title = document.createElement("span");
            title.textContent = label;
            head.append(title);
            if (typeof count === "number") {
                const badge = document.createElement("span");
                badge.className = "qj-group-count numeric";
                badge.textContent = String(count);
                head.append(badge);
            }
            qjResults.append(head);
        }

        function buildEmployeeRow(emp) {
            const row = document.createElement("div");
            row.className = "qj-emp-row";
            row.setAttribute("data-qj-item", "emp");
            row.setAttribute("data-qj-href", emp.chart_url);
            row.setAttribute("role", "option");

            const mainLink = document.createElement("a");
            mainLink.className = "qj-emp-main";
            mainLink.href = emp.chart_url;
            const nameEl = document.createElement("strong");
            nameEl.textContent = emp.full_name;
            const metaEl = document.createElement("small");
            metaEl.textContent = emp.position
                ? `${emp.employee_no} · ${emp.office} · ${emp.position}`
                : `${emp.employee_no} · ${emp.office}`;
            mainLink.append(nameEl, metaEl);

            const acts = document.createElement("div");
            acts.className = "qj-emp-acts";

            const mkChip = (label, href, primary) => {
                const a = document.createElement("a");
                a.className = "qj-act-chip" + (primary ? " is-primary" : "");
                a.href = href;
                a.textContent = label;
                return a;
            };

            acts.append(
                mkChip("Chart", emp.chart_url, true),
                mkChip("APE", emp.ape_url || emp.chart_url, false),
                mkChip("History", emp.history_url, false),
                mkChip("+ Visit", emp.visit_url, false)
            );
            row.append(mainLink, acts);
            return row;
        }

        function buildCommandRow(cmd) {
            const row = document.createElement("button");
            row.type = "button";
            row.className = "qj-cmd-row";
            row.setAttribute("data-qj-item", "cmd");
            row.setAttribute("data-qj-cmd-id", cmd.id);
            row.setAttribute("role", "option");

            const icBox = document.createElement("span");
            icBox.className = "qj-cmd-ic";
            icBox.appendChild(createSvgIcon(cmd.icon));

            const copy = document.createElement("span");
            copy.className = "qj-cmd-copy";
            const title = document.createElement("strong");
            title.textContent = cmd.label;
            const sub = document.createElement("small");
            sub.textContent = cmd.sub || "";
            copy.append(title, sub);

            const meta = document.createElement("span");
            meta.className = "qj-cmd-meta";

            const liveState = getLiveStateBadge(cmd);
            if (liveState) {
                const stPill = document.createElement("span");
                stPill.className = `qj-cmd-badge is-${liveState.tone}`;
                stPill.textContent = liveState.text;
                meta.append(stPill);
            } else if (cmd.badge) {
                const bPill = document.createElement("span");
                bPill.className = `qj-cmd-badge is-${cmd.tone || "neutral"} numeric`;
                bPill.textContent = cmd.badge;
                meta.append(bPill);
            }

            if (cmd.chord) {
                const kWrap = document.createElement("span");
                kWrap.className = "qj-cmd-chord";
                formatChordKeys(cmd.chord).forEach(k => {
                    const kbd = document.createElement("kbd");
                    kbd.textContent = k;
                    kWrap.append(kbd);
                });
                meta.append(kWrap);
            }

            row.append(icBox, copy, meta);
            row.addEventListener("click", () => executeCommand(cmd));
            return row;
        }

        function renderPalette() {
            if (!qjResults) return;
            const prevActiveId = qjResults.querySelector("[data-qj-item].is-active")?.getAttribute("data-qj-cmd-id") || "";
            qjResults.replaceChildren();

            const rawQuery = (qjInput?.value || "").trim();
            if (qjClearBtn) qjClearBtn.hidden = rawQuery === "";
            const isHelpQuery = rawQuery === "?";
            const tokens = isHelpQuery ? [] : rawQuery.toLowerCase().split(/\s+/).filter(Boolean);

            const showEmployees = Boolean(qjEndpoint) && !isHelpQuery && (qjActiveTab === "all" || qjActiveTab === "employees");
            const showCommands = qjActiveTab !== "employees";

            let totalItems = 0;

            // 1. Live Employee Matches (Clinic Workspace only; pre-filter cached results immediately so stale hits never steal Enter)
            if (showEmployees) {
                const visibleEmps = tokens.length
                    ? qjEmployees.filter(emp => {
                        const hay = `${emp.full_name || ""} ${emp.employee_no || ""} ${emp.office || ""} ${emp.position || ""}`.toLowerCase();
                        return tokens.every(tok => hay.includes(tok));
                    })
                    : qjEmployees;
                if (visibleEmps.length) {
                    const empSlice = (qjActiveTab === "all" && !tokens.length) ? visibleEmps.slice(0, 4) : visibleEmps;
                    appendGroupHeading(tokens.length ? "Matching Employees" : "Quick Employee Lookup", visibleEmps.length);
                    empSlice.forEach(emp => {
                        qjResults.append(buildEmployeeRow(emp));
                        totalItems++;
                    });
                } else if (qjActiveTab === "employees") {
                    const msg = document.createElement("p");
                    msg.className = "qj-hint";
                    msg.textContent = qjEmpLoading ? "Searching active DepEd RO I employees…" : "No active employees match that search.";
                    qjResults.append(msg);
                }
            }

            // 2. Filtered Workspace & Display Commands
            if (showCommands) {
                let matched = qjCommands.filter(cmd => {
                    if (isHelpQuery) return Boolean(cmd.chord);
                    if (qjActiveTab !== "all" && cmd.cat !== qjActiveTab) return false;
                    return scoreCommand(cmd, tokens) > 0;
                });

                if (tokens.length) {
                    matched = matched
                        .map(cmd => ({ cmd, score: scoreCommand(cmd, tokens) }))
                        .sort((a, b) => b.score - a.score)
                        .map(entry => entry.cmd);
                }

                if (matched.length) {
                    if (isHelpQuery) {
                        appendGroupHeading("Keyboard Shortcuts Reference", matched.length);
                        matched.forEach(cmd => {
                            qjResults.append(buildCommandRow(cmd));
                            totalItems++;
                        });
                    } else if (tokens.length) {
                        appendGroupHeading("Matching Shortcuts & Commands", matched.length);
                        matched.forEach(cmd => {
                            qjResults.append(buildCommandRow(cmd));
                            totalItems++;
                        });
                    } else {
                        const byCat = new Map();
                        matched.forEach(cmd => {
                            const key = cmd.cat || "display";
                            if (!byCat.has(key)) byCat.set(key, []);
                            byCat.get(key).push(cmd);
                        });
                        byCat.forEach((list, catKey) => {
                            appendGroupHeading(QJ_GROUP_TITLES[catKey] || catKey, list.length);
                            list.forEach(cmd => {
                                qjResults.append(buildCommandRow(cmd));
                                totalItems++;
                            });
                        });
                    }
                }
            }

            if (totalItems === 0 && qjActiveTab !== "employees") {
                const empty = document.createElement("p");
                empty.className = "qj-hint";
                empty.textContent = qjEmpLoading
                    ? "Searching employees and shortcuts…"
                    : "No matching shortcuts or records. Try “bp”, “dark”, “csv”, or type “?” for keyboard chords.";
                qjResults.append(empty);
                qjActiveIdx = -1;
                return;
            }

            const renderedRows = Array.from(qjResults.querySelectorAll("[data-qj-item]"));
            renderedRows.forEach((row, idx) => {
                row.addEventListener("mouseenter", () => {
                    qjActiveIdx = idx;
                    syncQjHighlight();
                });
            });

            if (prevActiveId) {
                const foundIdx = renderedRows.findIndex(r => r.getAttribute("data-qj-cmd-id") === prevActiveId);
                qjActiveIdx = foundIdx >= 0 ? foundIdx : 0;
            } else {
                qjActiveIdx = 0;
            }
            syncQjHighlight();
        }

        async function fetchQjEmployees(term) {
            if (!qjEndpoint) return;
            if (qjAbort) qjAbort.abort();
            qjAbort = typeof AbortController !== "undefined" ? new AbortController() : null;
            qjEmpLoading = true;
            const sep = qjEndpoint.includes("?") ? "&" : "?";
            const url = qjEndpoint + sep + "q=" + encodeURIComponent(term);
            try {
                const resp = await fetch(url, {
                    credentials: "same-origin",
                    headers: { "X-Requested-With": "fetch" },
                    signal: qjAbort ? qjAbort.signal : undefined,
                });
                if (!resp.ok) return;
                const data = await resp.json();
                if (data && data.ok) {
                    qjEmployees = Array.isArray(data.items) ? data.items : [];
                    qjEmpLoadedOnce = true;
                }
            } catch {
                // Ignore aborted fetch
            } finally {
                qjEmpLoading = false;
                if (!qjModal.hidden) renderPalette();
            }
        }

        function setQjTab(tabId) {
            qjActiveTab = tabId;
            qjTabs.forEach(btn => {
                const active = btn.getAttribute("data-qj-tab") === tabId;
                btn.classList.toggle("is-active", active);
                btn.setAttribute("aria-selected", active ? "true" : "false");
            });
            renderPalette();
        }

        function closeQj() {
            if (qjModal.hidden) return;
            qjModal.hidden = true;
            document.body.classList.remove("qj-open");
            if (qjToast) qjToast.hidden = true;
            qjLastFocus?.focus();
        }

        function openQj(initialQuery = "") {
            hideChordHud();
            qjLastFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
            qjModal.hidden = false;
            document.body.classList.add("qj-open");
            setQjTab("all");
            if (qjInput) {
                qjInput.value = initialQuery;
                qjInput.focus();
                qjInput.select();
            }
            renderPalette();
            if (qjEndpoint && (!qjEmpLoadedOnce || initialQuery !== "?")) {
                fetchQjEmployees(initialQuery === "?" ? "" : initialQuery);
            }
        }

        qjOpenBtns.forEach(btn => btn.addEventListener("click", () => openQj("")));
        qjCloseBtns.forEach(btn => btn.addEventListener("click", closeQj));
        qjClearBtn?.addEventListener("click", () => {
            if (qjInput) {
                qjInput.value = "";
                qjInput.focus();
            }
            renderPalette();
            if (qjEndpoint) fetchQjEmployees("");
        });
        qjTabs.forEach(btn => {
            btn.addEventListener("click", () => {
                setQjTab(btn.getAttribute("data-qj-tab") || "all");
                qjInput?.focus();
            });
        });
        qjModal.addEventListener("click", ev => {
            if (ev.target === qjModal) closeQj();
        });

        qjInput?.addEventListener("input", () => {
            const val = qjInput.value.trim();
            renderPalette();
            if (qjEndpoint && val !== "?") {
                window.clearTimeout(qjTimer);
                qjTimer = window.setTimeout(() => fetchQjEmployees(val), 115);
            }
        });

        qjInput?.addEventListener("keydown", ev => {
            const rows = Array.from(qjResults?.querySelectorAll("[data-qj-item]") || []);
            if (ev.key === "ArrowDown" && rows.length) {
                ev.preventDefault();
                qjActiveIdx = (qjActiveIdx + 1) % rows.length;
                syncQjHighlight();
            } else if (ev.key === "ArrowUp" && rows.length) {
                ev.preventDefault();
                qjActiveIdx = (qjActiveIdx - 1 + rows.length) % rows.length;
                syncQjHighlight();
            } else if (ev.key === "Tab" && qjTabs.length > 1) {
                ev.preventDefault();
                const curIdx = qjTabs.findIndex(b => b.getAttribute("data-qj-tab") === qjActiveTab);
                const nextIdx = (curIdx + (ev.shiftKey ? -1 : 1) + qjTabs.length) % qjTabs.length;
                setQjTab(qjTabs[nextIdx].getAttribute("data-qj-tab") || "all");
            } else if (ev.key === "Enter" && rows[qjActiveIdx]) {
                ev.preventDefault();
                const activeRow = rows[qjActiveIdx];
                if (activeRow.getAttribute("data-qj-item") === "emp") {
                    const href = activeRow.getAttribute("data-qj-href");
                    if (href) {
                        closeQj();
                        window.location.assign(href);
                    }
                } else {
                    const cmdId = activeRow.getAttribute("data-qj-cmd-id");
                    const cmd = qjCommands.find(c => c.id === cmdId);
                    if (cmd) executeCommand(cmd);
                }
            }
        });

        function isTypingTarget(el) {
            if (!(el instanceof HTMLElement)) return false;
            if (el.isContentEditable) return true;
            const tag = el.tagName;
            return tag === "INPUT" || tag === "TEXTAREA" || tag === "SELECT";
        }

        document.addEventListener("keydown", ev => {
            const keyLower = (ev.key || "").toLowerCase();

            // Ctrl+K / Cmd+K toggles Command Palette from anywhere
            if ((ev.ctrlKey || ev.metaKey) && keyLower === "k") {
                ev.preventDefault();
                if (qjModal.hidden) openQj("");
                else closeQj();
                return;
            }

            // Escape closes open Command Palette or cancels pending G-chord
            if (ev.key === "Escape") {
                if (!qjModal.hidden) {
                    ev.preventDefault();
                    closeQj();
                    return;
                }
                if (qjChordActive) {
                    ev.preventDefault();
                    hideChordHud();
                    return;
                }
            }

            // Alt+D toggles Dark / Light Mode instantly anywhere
            if (ev.altKey && !ev.ctrlKey && !ev.metaKey && keyLower === "d") {
                if (portalDisplayApi) {
                    ev.preventDefault();
                    const msg = portalDisplayApi.toggleTheme();
                    if (!qjModal.hidden) {
                        showQjToast(msg);
                        renderPalette();
                    } else {
                        showChordHud(msg, [], 1500);
                    }
                }
                return;
            }

            // Remaining single-key & G-chord shortcuts only fire outside text inputs and when modal is closed
            if (!qjModal.hidden || ev.ctrlKey || ev.metaKey || ev.altKey || isTypingTarget(ev.target)) {
                return;
            }

            if (qjChordActive) {
                const targetCmd = qjGChords.get(keyLower);
                hideChordHud();
                if (targetCmd) {
                    ev.preventDefault();
                    executeCommand(targetCmd);
                }
                return;
            }

            if (ev.key === "/") {
                ev.preventDefault();
                openQj("");
                return;
            }

            if (ev.key === "?") {
                ev.preventDefault();
                openQj("?");
                return;
            }

            if (keyLower === "g" && qjGChords.size > 0) {
                ev.preventDefault();
                qjChordActive = true;
                const hints = [];
                const priority = qjMode === "clinic"
                    ? [["H", "Overview"], ["B", "BP Rounds"], ["N", "New Visit"], ["Q", "Pending"], ["F", "Follow-ups"], ["C", "Consults"]]
                    : (qjMode === "employee"
                        ? [["H", "My Health"], ["U", "Upload Lab"], ["L", "Lab Trends"], ["N", "Ask Clinic"], ["A", "APE Profile"], ["M", "History"]]
                        : [["H", "Directory"], ["A", "Audit Log"], ["W", "Switch Mode"], [",", "Settings"]]);
                priority.forEach(([k, label]) => {
                    if (qjGChords.has(k.toLowerCase())) hints.push([k, label]);
                });
                showChordHud("Go to…", hints, 2000);
            }
        });
    }

    // 20C. Unsaved-Changes Protection Across Clinical & Health Forms (beforeunload)
    const GUARDED_ACTIONS = new Set([
        "save_visit",
        "save_profile",
        "save_assessment",
        "save_review",
        "save_consultation_clinical",
        "create_consultation",
        "save_checkin",
    ]);
    const guardedForms = Array.from(document.querySelectorAll("form")).filter(form => {
        if (form.matches("[data-bp-review-form], [data-checkin-form], [data-consult-request-form], [data-guard-unsaved]")) {
            return true;
        }
        const act = form.querySelector('input[name="action"]')?.value || "";
        return GUARDED_ACTIONS.has(act);
    });
    if (guardedForms.length) {
        let hasUnsavedEdits = false;
        let submittingCleanly = false;
        const markDirty = () => { hasUnsavedEdits = true; };
        const clearDirty = () => { submittingCleanly = true; hasUnsavedEdits = false; };

        guardedForms.forEach(form => {
            form.addEventListener("input", markDirty);
            form.addEventListener("change", markDirty);
            form.addEventListener("submit", clearDirty);
        });
        // Also clear guard when programmatic BP review action buttons trigger submission
        document.querySelectorAll("[data-bp-save-draft-btn], [data-bp-add-div-btn], [data-bp-review-btn], [data-bp-commit-btn]").forEach(btn => {
            btn.addEventListener("click", clearDirty);
        });
        window.addEventListener("beforeunload", ev => {
            if (hasUnsavedEdits && !submittingCleanly) {
                ev.preventDefault();
                ev.returnValue = "";
            }
        });
    }

    // 20D. Interactive Longitudinal Biomarker Trend Suite ([data-lbt-suite])
    // Powers Spotlight chart switching, full per-point hover/tap/keyboard inspection, Prev/Next stepping,
    // dynamic consultation & scan links, and unified trend + baseline filtering (100% CSP-safe).
    document.querySelectorAll("[data-lbt-suite]").forEach(suite => {
        const panels = Array.from(suite.querySelectorAll("[data-lbt-panel]"));
        const cards = Array.from(suite.querySelectorAll("[data-lbt-card]"));
        const baseCards = Array.from(suite.querySelectorAll("[data-lbt-base-card]"));
        const baseSection = suite.querySelector("[data-lbt-baselines-sec]");
        const gridEmptyNote = suite.querySelector("[data-lbt-grid-empty]");
        const filterBtns = Array.from(suite.querySelectorAll("[data-lbt-filter]"));
        const spotlight = suite.querySelector("[data-lbt-spotlight]");

        function syncInspectorFromNode(panelEl, nodeEl) {
            if (!panelEl || !nodeEl) return;
            const inspector = panelEl.querySelector("[data-lbt-inspector]");
            if (!inspector) return;
            const nodes = Array.from(panelEl.querySelectorAll("[data-lbt-point]"));
            const idx = nodes.indexOf(nodeEl);
            nodes.forEach(n => {
                const active = n === nodeEl;
                n.classList.toggle("is-selected", active);
                n.setAttribute("aria-pressed", active ? "true" : "false");
            });

            const setText = (sel, val) => {
                const el = inspector.querySelector(sel);
                if (el) el.textContent = val;
            };
            setText("[data-insp-val]", nodeEl.getAttribute("data-val") || "");
            setText("[data-insp-date]", nodeEl.getAttribute("data-date") || "");
            setText("[data-insp-delta]", nodeEl.getAttribute("data-delta") || "");
            setText("[data-insp-lab]", nodeEl.getAttribute("data-lab") || "");
            setText("[data-insp-ref]", nodeEl.getAttribute("data-ref") || "");
            setText("[data-insp-report-no]", nodeEl.getAttribute("data-report-no") || "");

            // Live clinical status pill
            const statusEl = inspector.querySelector("[data-insp-status]");
            if (statusEl) {
                statusEl.textContent = nodeEl.getAttribute("data-status") || "";
                statusEl.className = "lbt-insp-status " + (nodeEl.getAttribute("data-status-cls") || "is-review");
            }

            // Optional printed lab remark
            const remarkEl = inspector.querySelector("[data-insp-remark]");
            if (remarkEl) {
                const rm = (nodeEl.getAttribute("data-remark") || "").trim();
                remarkEl.hidden = rm === "";
                remarkEl.textContent = rm !== "" ? (" · Note: " + rm) : "";
            }

            // Stepper counter & disabled boundaries
            const posEl = inspector.querySelector("[data-insp-pos]");
            if (posEl && idx >= 0) {
                posEl.textContent = (idx + 1) + " / " + nodes.length;
            }
            const prevBtn = inspector.querySelector('[data-lbt-step="-1"]');
            const nextBtn = inspector.querySelector('[data-lbt-step="1"]');
            if (prevBtn) prevBtn.disabled = idx <= 0;
            if (nextBtn) nextBtn.disabled = idx < 0 || idx >= nodes.length - 1;

            // Source report link
            const repLink = inspector.querySelector("[data-insp-report-link]");
            const repHref = nodeEl.getAttribute("data-report-href");
            if (repLink && repHref) {
                repLink.setAttribute("href", repHref);
            }

            // Dynamic per-point Consultation CTA (Employee view)
            const consultLink = inspector.querySelector("[data-insp-consult-link]");
            if (consultLink) {
                const cHref = nodeEl.getAttribute("data-consult-href") || "";
                const cLbl = nodeEl.getAttribute("data-consult-label") || "Discuss with clinic";
                const cFlagged = nodeEl.getAttribute("data-consult-flagged") === "1";
                if (cHref) {
                    consultLink.setAttribute("href", cHref);
                    consultLink.hidden = false;
                    consultLink.classList.toggle("primary", cFlagged);
                    consultLink.classList.toggle("secondary", !cFlagged);
                    const lblSpan = consultLink.querySelector("[data-insp-consult-label]");
                    if (lblSpan) lblSpan.textContent = cLbl;
                } else {
                    consultLink.hidden = true;
                }
            }

            // Dynamic per-point Original Scan lightbox link (Clinic view)
            const scanLink = inspector.querySelector("[data-insp-scan-link]");
            if (scanLink) {
                const sHref = nodeEl.getAttribute("data-scan-href") || "";
                if (sHref) {
                    scanLink.hidden = false;
                    scanLink.setAttribute("href", sHref);
                    scanLink.setAttribute("data-scan-viewer", sHref);
                    scanLink.setAttribute("data-scan-mime", nodeEl.getAttribute("data-scan-mime") || "image/jpeg");
                    scanLink.setAttribute("data-scan-title", nodeEl.getAttribute("data-scan-title") || "Laboratory report");
                    scanLink.setAttribute("data-scan-sub", nodeEl.getAttribute("data-scan-sub") || "");
                } else {
                    scanLink.hidden = true;
                }
            }
        }

        function selectSeries(seriesId, scrollToSpot = false) {
            let matchedPanel = null;
            panels.forEach(p => {
                const match = p.getAttribute("data-lbt-panel") === seriesId;
                p.hidden = !match;
                p.classList.toggle("is-active", match);
                if (match) matchedPanel = p;
            });
            cards.forEach(card => {
                const match = card.getAttribute("data-lbt-target") === seriesId;
                card.classList.toggle("is-selected", match);
                const btn = card.querySelector("[data-lbt-select]");
                if (btn) btn.setAttribute("aria-pressed", match ? "true" : "false");
            });
            if (matchedPanel) {
                const nodes = Array.from(matchedPanel.querySelectorAll("[data-lbt-point]"));
                if (nodes.length) {
                    syncInspectorFromNode(matchedPanel, nodes[nodes.length - 1]);
                }
                if (scrollToSpot && spotlight && window.innerWidth <= 900) {
                    spotlight.scrollIntoView({ behavior: "smooth", block: "nearest" });
                }
            }
        }

        // Bind hover, focus, tap, keyboard scrubbing (ArrowLeft/Right/Home/End), and Prev/Next steppers
        panels.forEach(panelEl => {
            const nodes = Array.from(panelEl.querySelectorAll("[data-lbt-point]"));
            nodes.forEach((node, idx) => {
                const inspect = () => syncInspectorFromNode(panelEl, node);
                node.addEventListener("mouseenter", inspect);
                node.addEventListener("focus", inspect);
                node.addEventListener("click", inspect);
                node.addEventListener("keydown", ev => {
                    if (ev.key === "Enter" || ev.key === " ") {
                        ev.preventDefault();
                        inspect();
                    } else if (ev.key === "ArrowLeft" && idx > 0) {
                        ev.preventDefault();
                        nodes[idx - 1].focus();
                        syncInspectorFromNode(panelEl, nodes[idx - 1]);
                    } else if (ev.key === "ArrowRight" && idx < nodes.length - 1) {
                        ev.preventDefault();
                        nodes[idx + 1].focus();
                        syncInspectorFromNode(panelEl, nodes[idx + 1]);
                    } else if (ev.key === "Home" && nodes.length) {
                        ev.preventDefault();
                        nodes[0].focus();
                        syncInspectorFromNode(panelEl, nodes[0]);
                    } else if (ev.key === "End" && nodes.length) {
                        ev.preventDefault();
                        nodes[nodes.length - 1].focus();
                        syncInspectorFromNode(panelEl, nodes[nodes.length - 1]);
                    }
                });
            });

            panelEl.querySelectorAll("[data-lbt-step]").forEach(btn => {
                btn.addEventListener("click", () => {
                    if (!nodes.length) return;
                    const delta = parseInt(btn.getAttribute("data-lbt-step") || "0", 10);
                    const curIdx = Math.max(0, nodes.findIndex(n => n.classList.contains("is-selected")));
                    const nextIdx = Math.min(nodes.length - 1, Math.max(0, curIdx + delta));
                    syncInspectorFromNode(panelEl, nodes[nextIdx]);
                });
            });

            // Initialize boundary disabled state on the initially active panel
            if (!panelEl.hidden && nodes.length) {
                syncInspectorFromNode(panelEl, nodes[nodes.length - 1]);
            }
        });

        // Bind selectable sparkline cards to Spotlight stage
        suite.querySelectorAll("[data-lbt-select]").forEach(btn => {
            btn.addEventListener("click", () => {
                const targetId = btn.getAttribute("data-lbt-select");
                if (targetId) selectSeries(targetId, true);
            });
        });

        // Bind instant zero-reload panel & flagged filter chips across BOTH sparkline cards & baselines
        filterBtns.forEach(btn => {
            btn.addEventListener("click", () => {
                const mode = btn.getAttribute("data-lbt-filter") || "all";
                filterBtns.forEach(b => {
                    const active = b === btn;
                    b.classList.toggle("is-active", active);
                    b.setAttribute("aria-pressed", active ? "true" : "false");
                });
                const matchesMode = el => {
                    if (mode === "flagged") {
                        return el.getAttribute("data-lbt-flagged") === "1";
                    }
                    if (mode.startsWith("panel:")) {
                        return el.getAttribute("data-lbt-panel-name") === mode.slice(6);
                    }
                    return true;
                };

                let firstVisibleId = null;
                let currentStillVisible = false;
                let visibleTrends = 0;
                cards.forEach(card => {
                    const show = matchesMode(card);
                    card.hidden = !show;
                    if (show) {
                        visibleTrends++;
                        const tid = card.getAttribute("data-lbt-target");
                        if (!firstVisibleId) firstVisibleId = tid;
                        if (card.classList.contains("is-selected")) currentStillVisible = true;
                    }
                });
                if (gridEmptyNote) {
                    gridEmptyNote.hidden = visibleTrends > 0;
                }
                if (!currentStillVisible && firstVisibleId) {
                    selectSeries(firstVisibleId, false);
                }

                let visibleBases = 0;
                baseCards.forEach(bCard => {
                    const show = matchesMode(bCard);
                    bCard.hidden = !show;
                    if (show) visibleBases++;
                });
                if (baseSection) {
                    baseSection.hidden = baseCards.length > 0 && visibleBases === 0;
                }
            });
        });
    });

    // 20E. Scroll-Reactive iOS Frosted Glass Topbar State
    // Gently deepens glass contrast & elevation after 12px of vertical scroll.
    const glassTopbar = document.querySelector("body.workspace .topbar");
    if (glassTopbar) {
        let scrolledState = false;
        const syncTopbarGlass = () => {
            const next = window.scrollY > 12;
            if (next !== scrolledState) {
                scrolledState = next;
                glassTopbar.classList.toggle("is-scrolled", next);
            }
        };
        syncTopbarGlass();
        window.addEventListener("scroll", syncTopbarGlass, { passive: true });
    }

    // 20F. Display & Accessibility Settings (Theme Light/Dark/System + Dynamic Font Scale)
    // Syncs SameSite=Lax cookies so PHP emits zero-flash classes on <html> under strict CSP.
    (function initDisplayPreferences() {
        const root = document.documentElement;
        const VALID_THEMES = new Set(["light", "dark", "system"]);
        const VALID_FONTS = new Set(["sm", "md", "lg", "xl"]);
        const FONT_META = {
            sm: "Compact · 14px",
            md: "Default · 15px",
            lg: "Large · 16.5px",
            xl: "Extra Large · 18px",
        };
        const THEME_META = { light: "Light", dark: "Dark", system: "System" };
        const darkMql = window.matchMedia ? window.matchMedia("(prefers-color-scheme: dark)") : null;

        function setPrefCookie(name, value) {
            const secure = window.location.protocol === "https:" ? "; Secure" : "";
            document.cookie = `${name}=${encodeURIComponent(value)}; Path=/; Max-Age=31536000; SameSite=Lax${secure}`;
        }

        function currentThemePref() {
            for (const t of VALID_THEMES) {
                if (root.classList.contains(`theme-${t}`)) return t;
            }
            return "light";
        }

        function currentFontPref() {
            for (const f of VALID_FONTS) {
                if (root.classList.contains(`fs-${f}`)) return f;
            }
            return "md";
        }

        function applyResolvedDark(theme) {
            const isDark = theme === "dark" || (theme === "system" && Boolean(darkMql && darkMql.matches));
            root.classList.toggle("is-dark-active", isDark);
            const metaTc = document.querySelector('meta[name="theme-color"]');
            if (metaTc) {
                metaTc.setAttribute("content", isDark ? "#000000" : "#f3f5f8");
            }
        }

        // Sync initial OS preference for System mode immediately on boot
        applyResolvedDark(currentThemePref());
        if (darkMql && typeof darkMql.addEventListener === "function") {
            darkMql.addEventListener("change", () => {
                if (currentThemePref() === "system") {
                    applyResolvedDark("system");
                }
            });
        }

        const FONT_STEPS = ["sm", "md", "lg", "xl"];
        const panel = document.querySelector("[data-display-settings]");
        const themeBtns = panel ? Array.from(panel.querySelectorAll("[data-set-theme]")) : [];
        const fontBtns = panel ? Array.from(panel.querySelectorAll("[data-set-font]")) : [];
        const hcBtn = panel ? panel.querySelector("[data-toggle-hc]") : null;
        const cbBtn = panel ? panel.querySelector("[data-toggle-cb]") : null;
        const themeLbl = panel ? panel.querySelector("[data-theme-label]") : null;
        const fontLbl = panel ? panel.querySelector("[data-font-label]") : null;
        const resetBtn = panel ? panel.querySelector("[data-disp-reset]") : null;
        const savedPill = panel ? panel.querySelector("[data-disp-saved]") : null;
        let savedTimer = null;

        function currentHcPref() {
            return root.classList.contains("a11y-hc");
        }

        function currentCbPref() {
            return root.classList.contains("a11y-cb");
        }

        function flashSaved() {
            if (!savedPill) return;
            savedPill.classList.add("is-visible");
            if (savedTimer) window.clearTimeout(savedTimer);
            savedTimer = window.setTimeout(() => savedPill.classList.remove("is-visible"), 1800);
        }

        function syncSettingsUi(theme, font, hc, cb) {
            if (!panel) return;
            themeBtns.forEach(btn => {
                const active = btn.getAttribute("data-set-theme") === theme;
                btn.classList.toggle("is-selected", active);
                btn.setAttribute("aria-checked", active ? "true" : "false");
            });
            fontBtns.forEach(btn => {
                const active = btn.getAttribute("data-set-font") === font;
                btn.classList.toggle("is-selected", active);
                btn.setAttribute("aria-checked", active ? "true" : "false");
            });
            if (hcBtn) {
                hcBtn.classList.toggle("is-on", hc);
                hcBtn.setAttribute("aria-checked", hc ? "true" : "false");
            }
            if (cbBtn) {
                cbBtn.classList.toggle("is-on", cb);
                cbBtn.setAttribute("aria-checked", cb ? "true" : "false");
            }
            if (themeLbl) themeLbl.textContent = THEME_META[theme] || "Light";
            if (fontLbl) fontLbl.textContent = FONT_META[font] || FONT_META.md;
            if (resetBtn) resetBtn.hidden = theme === "light" && font === "md" && !hc && !cb;
        }

        function applyTheme(theme) {
            if (!VALID_THEMES.has(theme)) return;
            VALID_THEMES.forEach(t => root.classList.remove(`theme-${t}`));
            root.classList.add(`theme-${theme}`);
            applyResolvedDark(theme);
            setPrefCookie("deped_ui_theme", theme);
            syncSettingsUi(theme, currentFontPref(), currentHcPref(), currentCbPref());
            flashSaved();
        }

        function applyFont(font) {
            if (!VALID_FONTS.has(font)) return;
            VALID_FONTS.forEach(f => root.classList.remove(`fs-${f}`));
            root.classList.add(`fs-${font}`);
            setPrefCookie("deped_ui_font", font);
            syncSettingsUi(currentThemePref(), font, currentHcPref(), currentCbPref());
            flashSaved();
        }

        function applyHc(enabled) {
            root.classList.toggle("a11y-hc", Boolean(enabled));
            setPrefCookie("deped_ui_hc", enabled ? "1" : "0");
            syncSettingsUi(currentThemePref(), currentFontPref(), Boolean(enabled), currentCbPref());
            flashSaved();
        }

        function applyCb(enabled) {
            root.classList.toggle("a11y-cb", Boolean(enabled));
            setPrefCookie("deped_ui_cb", enabled ? "1" : "0");
            syncSettingsUi(currentThemePref(), currentFontPref(), currentHcPref(), Boolean(enabled));
            flashSaved();
        }

        // Expose live display actions to the Ctrl+K Command Palette & Alt+D shortcut on every page
        portalDisplayApi = {
            getState() {
                const font = currentFontPref();
                return {
                    theme: currentThemePref(),
                    isDark: root.classList.contains("is-dark-active"),
                    font,
                    fontLabel: FONT_META[font] || FONT_META.md,
                    hc: currentHcPref(),
                    cb: currentCbPref(),
                };
            },
            toggleTheme() {
                const next = root.classList.contains("is-dark-active") ? "light" : "dark";
                applyTheme(next);
                return next === "dark" ? "Dark Mode enabled (OLED black)" : "Light Mode enabled";
            },
            toggleHc() {
                const next = !currentHcPref();
                applyHc(next);
                return next ? "High-Contrast Mode enabled" : "High-Contrast Mode off";
            },
            toggleCb() {
                const next = !currentCbPref();
                applyCb(next);
                return next ? "Colorblind-Safe Palette enabled" : "Colorblind-Safe Palette off";
            },
            stepFont(delta) {
                const idx = Math.max(0, FONT_STEPS.indexOf(currentFontPref()));
                const nextIdx = Math.min(FONT_STEPS.length - 1, Math.max(0, idx + delta));
                const nextFont = FONT_STEPS[nextIdx];
                if (nextIdx === idx) {
                    return `Already at ${FONT_META[nextFont]}`;
                }
                applyFont(nextFont);
                return `Text size: ${FONT_META[nextFont]}`;
            },
        };

        if (!panel) return;

        themeBtns.forEach(btn => {
            btn.addEventListener("click", () => applyTheme(btn.getAttribute("data-set-theme") || "light"));
        });
        fontBtns.forEach(btn => {
            btn.addEventListener("click", () => applyFont(btn.getAttribute("data-set-font") || "md"));
        });
        if (hcBtn) {
            hcBtn.addEventListener("click", () => applyHc(!currentHcPref()));
        }
        if (cbBtn) {
            cbBtn.addEventListener("click", () => applyCb(!currentCbPref()));
        }
        if (resetBtn) {
            resetBtn.addEventListener("click", () => {
                applyTheme("light");
                applyFont("md");
                applyHc(false);
                applyCb(false);
            });
        }
    })();

    // 20G. Consultation Voice Dictation (Web Speech API — en-PH / fil-PH)
    // Inserts editable transcribed text cleanly into consultation textareas; never auto-submits.
    (function initVoiceDictation() {
        const bars = Array.from(document.querySelectorAll("[data-voice-dictation]"));
        if (!bars.length) return;

        const SpeechRec = window.SpeechRecognition || window.webkitSpeechRecognition;
        const isSecureOrigin = window.isSecureContext || window.location.hostname === "localhost" || window.location.hostname === "127.0.0.1";
        let activeStop = null;

        function formatElapsed(sec) {
            const m = Math.floor(sec / 60);
            const s = sec % 60;
            return `${m}:${s < 10 ? "0" : ""}${s}`;
        }

        function appendTranscript(textarea, chunk) {
            const clean = String(chunk || "").trim();
            if (!clean || !textarea) return;
            const existing = textarea.value;
            const needsSpace = existing.length > 0 && !/[\s\n]$/.test(existing);
            const capped = existing.length === 0 || /[.!?]\s*$/.test(existing)
                ? clean.charAt(0).toUpperCase() + clean.slice(1)
                : clean;
            const maxLen = parseInt(textarea.getAttribute("maxlength") || "0", 10);
            let next = existing + (needsSpace ? " " : "") + capped;
            if (maxLen > 0 && next.length > maxLen) {
                next = next.slice(0, maxLen);
            }
            textarea.value = next;
            textarea.dispatchEvent(new Event("input", { bubbles: true }));
        }

        bars.forEach(bar => {
            const targetId = bar.getAttribute("data-vd-target") || "";
            const textarea = targetId ? document.getElementById(targetId) : null;
            const toggleBtn = bar.querySelector("[data-vd-toggle]");
            const labelEl = bar.querySelector("[data-vd-label]");
            const timerEl = bar.querySelector("[data-vd-timer]");
            const statusEl = bar.querySelector("[data-vd-status]");
            const micIc = bar.querySelector(".vd-ic-mic");
            const stopIc = bar.querySelector(".vd-ic-stop");
            const langBtns = Array.from(bar.querySelectorAll("[data-vd-lang]"));

            if (!textarea || !toggleBtn) return;

            let lang = "en-PH";
            let recognition = null;
            let listening = false;
            let startedAt = 0;
            let tickHandle = null;

            if (!SpeechRec || !isSecureOrigin) {
                toggleBtn.disabled = true;
                bar.classList.add("is-unsupported");
                if (statusEl) {
                    statusEl.textContent = !isSecureOrigin
                        ? "Voice dictation requires HTTPS (type normally below)"
                        : "Voice dictation works in Chrome, Edge, or Safari";
                }
                return;
            }

            langBtns.forEach(lb => {
                lb.addEventListener("click", () => {
                    lang = lb.getAttribute("data-vd-lang") || "en-PH";
                    langBtns.forEach(b => {
                        const on = b === lb;
                        b.classList.toggle("is-active", on);
                        b.setAttribute("aria-pressed", on ? "true" : "false");
                    });
                    if (listening && statusEl) {
                        statusEl.textContent = `Switched to ${lang === "fil-PH" ? "Filipino" : "English"} — stop and tap Dictate to restart`;
                    }
                });
            });

            function setUiListening(on, msg, isErr) {
                listening = on;
                bar.classList.toggle("is-listening", on);
                bar.classList.toggle("is-error", Boolean(isErr));
                toggleBtn.setAttribute("aria-pressed", on ? "true" : "false");
                if (micIc) micIc.hidden = on;
                if (stopIc) stopIc.hidden = !on;
                if (labelEl) labelEl.textContent = on ? "Stop" : "Dictate";
                if (timerEl) {
                    timerEl.hidden = !on;
                    if (!on) timerEl.textContent = "0:00";
                }
                if (statusEl && msg) {
                    statusEl.textContent = msg;
                }
            }

            function stopListening(quietMsg) {
                if (tickHandle) {
                    window.clearInterval(tickHandle);
                    tickHandle = null;
                }
                const rec = recognition;
                recognition = null;
                if (rec) {
                    try { rec.stop(); } catch (_) {}
                }
                if (activeStop === stopListening) activeStop = null;
                setUiListening(false, quietMsg || "Review transcribed text before sending", false);
            }

            function startListening() {
                if (activeStop && activeStop !== stopListening) {
                    activeStop("Dictation paused");
                }
                try {
                    const rec = new SpeechRec();
                    rec.lang = lang;
                    rec.continuous = true;
                    rec.interimResults = true;
                    rec.maxAlternatives = 1;

                    rec.onstart = () => {
                        startedAt = Date.now();
                        activeStop = stopListening;
                        setUiListening(true, `Listening (${lang === "fil-PH" ? "Filipino" : "English"})… speak clearly`, false);
                        tickHandle = window.setInterval(() => {
                            if (timerEl) {
                                timerEl.textContent = formatElapsed(Math.floor((Date.now() - startedAt) / 1000));
                            }
                        }, 500);
                    };

                    rec.onresult = (ev) => {
                        let interim = "";
                        for (let i = ev.resultIndex; i < ev.results.length; i++) {
                            const res = ev.results[i];
                            const txt = res[0] ? res[0].transcript : "";
                            if (res.isFinal) {
                                appendTranscript(textarea, txt);
                            } else {
                                interim += txt;
                            }
                        }
                        if (statusEl) {
                            const trimmed = interim.trim();
                            statusEl.textContent = trimmed
                                ? `“${trimmed.slice(0, 90)}${trimmed.length > 90 ? "…" : ""}”`
                                : `Listening (${lang === "fil-PH" ? "Filipino" : "English"})…`;
                        }
                    };

                    rec.onerror = (ev) => {
                        const code = ev.error || "unknown";
                        const errMap = {
                            "not-allowed": "Microphone permission denied — allow mic access in browser settings.",
                            "service-not-allowed": "Speech recognition blocked by browser settings.",
                            "no-speech": "No speech detected — tap Dictate and try again.",
                            "audio-capture": "No microphone found on this device.",
                            "network": "Speech service unreachable — check internet or type directly.",
                        };
                        if (code !== "aborted") {
                            stopListening();
                            setUiListening(false, errMap[code] || "Dictation paused — you can continue typing below.", true);
                        }
                    };

                    rec.onend = () => {
                        if (listening) {
                            stopListening("Dictation complete — review & edit before sending");
                        }
                    };

                    recognition = rec;
                    rec.start();
                } catch (_) {
                    stopListening();
                    setUiListening(false, "Could not start microphone — you can type directly below.", true);
                }
            }

            toggleBtn.addEventListener("click", () => {
                if (listening) {
                    stopListening("Dictation stopped — review & edit before sending");
                } else {
                    startListening();
                }
            });
        });

        window.addEventListener("pagehide", () => {
            if (activeStop) activeStop();
        });
    })();

    // 20H. Offline Read-Aloud (Browser SpeechSynthesis) on Clinic Guidance Bubbles
    (function initClinicReadAloud() {
        const buttons = Array.from(document.querySelectorAll("[data-tts-read]"));
        if (!buttons.length) return;
        const synth = window.speechSynthesis;
        if (!synth || typeof window.SpeechSynthesisUtterance !== "function") {
            buttons.forEach(b => { b.hidden = true; });
            return;
        }
        let activeBtn = null;
        function resetAll() {
            buttons.forEach(b => {
                b.classList.remove("is-speaking");
                b.setAttribute("aria-pressed", "false");
                const lbl = b.querySelector("[data-tts-lbl]");
                if (lbl) lbl.textContent = "Listen";
            });
            activeBtn = null;
        }
        buttons.forEach(btn => {
            btn.addEventListener("click", () => {
                if (activeBtn === btn) {
                    synth.cancel();
                    resetAll();
                    return;
                }
                synth.cancel();
                resetAll();
                const text = (btn.getAttribute("data-tts-text") || "").trim();
                if (!text) return;
                const utt = new SpeechSynthesisUtterance(text);
                utt.lang = "en-PH";
                utt.rate = 0.98;
                utt.onend = resetAll;
                utt.onerror = resetAll;
                activeBtn = btn;
                btn.classList.add("is-speaking");
                btn.setAttribute("aria-pressed", "true");
                const lbl = btn.querySelector("[data-tts-lbl]");
                if (lbl) lbl.textContent = "Stop";
                synth.speak(utt);
            });
        });
        window.addEventListener("pagehide", () => synth.cancel());
    })();

    // 20I. ICT Personnel Archive Modal (Retired, Resigned, Transferred, Separated)
    (function initArchivePersonnelModal() {
        const modal = document.querySelector("[data-archive-modal]");
        if (!modal) return;
        const idInput = modal.querySelector("[data-archive-emp-id]");
        const nameEl = modal.querySelector("[data-archive-emp-name]");
        const metaEl = modal.querySelector("[data-archive-emp-meta]");
        const closeBtns = Array.from(modal.querySelectorAll("[data-archive-close]"));
        let lastFocus = null;

        function closeModal() {
            if (modal.hidden) return;
            modal.hidden = true;
            document.body.classList.remove("qj-open");
            lastFocus?.focus();
        }

        document.querySelectorAll("[data-archive-open]").forEach(btn => {
            btn.addEventListener("click", () => {
                lastFocus = btn;
                const empId = btn.getAttribute("data-emp-id") || "0";
                const empName = btn.getAttribute("data-emp-name") || "Employee";
                const empNo = btn.getAttribute("data-emp-no") || "";
                const empOffice = btn.getAttribute("data-emp-office") || "";
                if (idInput) idInput.value = empId;
                if (nameEl) nameEl.textContent = empName;
                if (metaEl) metaEl.textContent = [empNo, empOffice].filter(Boolean).join(" · ") || "DepEd Regional Office I";
                modal.hidden = false;
                document.body.classList.add("qj-open");
                modal.querySelector("select")?.focus();
            });
        });

        closeBtns.forEach(btn => btn.addEventListener("click", closeModal));
        modal.addEventListener("click", ev => {
            if (ev.target === modal) closeModal();
        });
        document.addEventListener("keydown", ev => {
            if (ev.key === "Escape" && !modal.hidden) {
                ev.preventDefault();
                closeModal();
            }
        });
    })();

    // 20J. Clinic One-Click Copy & Paste Non-Submitters Modal (Grouped Chat / Numbered Memo / Excel TSV)
    (function initCopyNonSubmittersModal() {
        const modal = document.querySelector("[data-copy-list-modal]");
        if (!modal) return;
        const textarea = modal.querySelector("[data-copy-textarea]");
        const copyBtn = modal.querySelector("[data-copy-do]");
        const toastEl = modal.querySelector("[data-copy-toast]");
        const fmtTabs = Array.from(modal.querySelectorAll("[data-copy-fmt]"));
        const closeBtns = Array.from(modal.querySelectorAll("[data-copy-list-close]"));

        let payload = { count: 0, grouped: "", numbered: "", tsv: "" };
        try {
            const parsed = JSON.parse(modal.getAttribute("data-copy-payload") || "{}");
            if (parsed && typeof parsed === "object") {
                payload = Object.assign(payload, parsed);
            }
        } catch {
            // Keep default empty payload
        }

        let activeFmt = "grouped";
        let toastTimer = 0;
        let lastFocus = null;

        function setFormat(fmt) {
            if (!["grouped", "numbered", "tsv"].includes(fmt)) return;
            activeFmt = fmt;
            fmtTabs.forEach(tab => {
                const on = tab.getAttribute("data-copy-fmt") === fmt;
                tab.classList.toggle("is-active", on);
                tab.setAttribute("aria-selected", on ? "true" : "false");
            });
            if (textarea) {
                textarea.value = String(payload[fmt] || "");
            }
        }

        function flashToast(msg) {
            if (!toastEl) return;
            toastEl.textContent = msg;
            toastEl.hidden = false;
            window.clearTimeout(toastTimer);
            toastTimer = window.setTimeout(() => { toastEl.hidden = true; }, 2600);
        }

        function closeModal() {
            if (modal.hidden) return;
            modal.hidden = true;
            document.body.classList.remove("qj-open");
            if (toastEl) toastEl.hidden = true;
            lastFocus?.focus();
        }

        document.querySelectorAll("[data-copy-list-open]").forEach(btn => {
            btn.addEventListener("click", () => {
                lastFocus = btn;
                setFormat(activeFmt);
                if (toastEl) toastEl.hidden = true;
                modal.hidden = false;
                document.body.classList.add("qj-open");
                copyBtn?.focus();
            });
        });

        fmtTabs.forEach(tab => {
            tab.addEventListener("click", () => setFormat(tab.getAttribute("data-copy-fmt") || "grouped"));
        });

        copyBtn?.addEventListener("click", async () => {
            const text = textarea ? textarea.value : String(payload[activeFmt] || "");
            if (!text) return;
            let copied = false;
            if (navigator.clipboard && typeof navigator.clipboard.writeText === "function") {
                try {
                    await navigator.clipboard.writeText(text);
                    copied = true;
                } catch {
                    copied = false;
                }
            }
            if (!copied && textarea) {
                textarea.focus();
                textarea.select();
                try {
                    copied = document.execCommand("copy");
                } catch {
                    copied = false;
                }
            }
            const fmtName = activeFmt === "tsv" ? "Spreadsheet columns" : (activeFmt === "numbered" ? "Numbered list" : "Office-grouped list");
            const cnt = Number(payload.count || 0);
            flashToast(copied
                ? `Copied ${cnt} ${cnt === 1 ? "employee" : "employees"} (${fmtName}) to clipboard.`
                : "Text selected — press Ctrl+C to copy.");
        });

        closeBtns.forEach(btn => btn.addEventListener("click", closeModal));
        modal.addEventListener("click", ev => {
            if (ev.target === modal) closeModal();
        });
        document.addEventListener("keydown", ev => {
            if (ev.key === "Escape" && !modal.hidden) {
                ev.preventDefault();
                closeModal();
            }
        });
    })();
})();
