"use strict";

/**
 * Client-side behavior for DepEd Employee Health:
 * 1. Dynamic add/remove laboratory result rows on the clinic review form.
 * 2. Double-submit guards ([data-once-form]) that preserve clicked submitter values (e.g. approve=1).
 * 3. Camera selection, live preview, full-page capture, still-image preview + Retake, file validation
 *    (PDF/JPG/PNG, <= 8 MB), and "Reading report…" submission lock on the upload screen.
 * 4. Print trigger ([data-print]) on printable views.
 */

const MAX_UPLOAD_BYTES = 8 * 1024 * 1024;
const ALLOWED_MIME = new Set(["application/pdf", "image/jpeg", "image/png"]);
const ALLOWED_EXT = /\.(?:pdf|jpe?g|png)$/i;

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

// --- 3. Unlimited multi-file batch scan upload, camera capture & live RapidOCR extraction (intake screen) ---
const upload = document.querySelector("[data-upload-form]");
if (upload) {
    const panel = upload.querySelector("[data-camera-panel]");
    const list = upload.querySelector("[data-camera-list]");
    const view = upload.querySelector("[data-camera-view]");
    const status = upload.querySelector("[data-camera-message]");
    const open = upload.querySelector("[data-camera-open]");
    const uploadTrigger = upload.querySelector("[data-upload-trigger]");
    const captureBtn = upload.querySelector("[data-capture]");
    const closeBtn = upload.querySelector("[data-camera-close]");
    const previewBox = upload.querySelector("[data-capture-preview]");
    const previewImg = upload.querySelector("[data-capture-image]");
    const previewTitle = upload.querySelector("[data-capture-title]");
    const previewMeta = upload.querySelector("[data-capture-meta]");
    const retakeBtn = upload.querySelector("[data-retake]");
    const clearCaptureBtn = upload.querySelector("[data-clear-capture]");
    const fileSummary = upload.querySelector("[data-file-summary]");
    const submit = upload.querySelector("[data-submit-report]") || upload.querySelector("button[type=submit]");
    const file = upload.querySelector("input[type=file]");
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
    const isClinic = upload.dataset.isClinic === "1";
    const batchEndpoint = upload.dataset.batchEndpoint || window.location.href;
    const csrfToken = upload.dataset.csrf || (upload.querySelector('input[name="csrf_token"]')?.value ?? "");
    const resultsBase = upload.dataset.resultsBase || "?page=diagnostics&view=results";
    const defaultSubmitText = submit ? submit.textContent : "Upload & extract all files";

    const DOC_TYPE_LABELS = {
        laboratory: "Laboratory",
        ecg: "ECG",
        xray: "X-Ray",
        other: "Other",
    };

    let stream;
    let previewUrl = "";
    let lastDeviceId = "";
    let submitting = false;
    let captureCounter = 0;
    let itemSeq = 0;
    const queue = [];

    function activeDocType() {
        const checked = upload.querySelector('input[name="document_type"]:checked');
        if (checked) return checked.value;
        const sel = upload.querySelector('select[name="document_type"]');
        return sel ? sel.value : "laboratory";
    }

    function syncTypeCards() {
        const current = activeDocType();
        typeCards.forEach(card => {
            const radio = card.querySelector('input[type="radio"]');
            card.classList.toggle("is-selected", Boolean(radio && radio.value === current));
        });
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
    syncTypeCards();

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

    function revokePreview() {
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
            previewUrl = "";
        }
        if (previewImg) previewImg.removeAttribute("src");
        if (previewBox) previewBox.hidden = true;
    }

    function stopCamera() {
        if (stream) {
            stream.getTracks().forEach(track => {
                track.onended = null;
                track.stop();
            });
            stream = undefined;
        }
        if (view) view.srcObject = null;
        if (captureBtn) captureBtn.disabled = true;
        if (panel) panel.hidden = true;
    }

    async function refreshCameraList(activeDeviceId) {
        if (!navigator.mediaDevices?.enumerateDevices || !list) return;
        const devices = (await navigator.mediaDevices.enumerateDevices()).filter(d => d.kind === "videoinput");
        list.replaceChildren(...devices.map((d, i) => new Option(d.label || "Camera " + (i + 1), d.deviceId)));
        if (activeDeviceId && devices.some(d => d.deviceId === activeDeviceId)) {
            list.value = activeDeviceId;
        } else if (list.options[0]) {
            list.value = list.options[0].value;
        }
        if (list.value) lastDeviceId = list.value;
    }

    async function startCamera(deviceId) {
        if (submitting || !view || !panel) return;
        if (!navigator.mediaDevices?.getUserMedia) {
            showMessage("Camera access requires http://localhost or HTTPS. Use Add scanned files instead.", "error");
            return;
        }
        if (open) open.disabled = true;
        stopCamera();
        try {
            const preferredId = deviceId || lastDeviceId;
            const constraints = preferredId
                ? { deviceId: { exact: preferredId }, width: { ideal: 1920 }, height: { ideal: 1080 } }
                : { facingMode: { ideal: "environment" }, width: { ideal: 1920 }, height: { ideal: 1080 } };
            try {
                stream = await navigator.mediaDevices.getUserMedia({ video: constraints, audio: false });
            } catch (firstError) {
                if (preferredId) {
                    stream = await navigator.mediaDevices.getUserMedia({ video: { width: { ideal: 1920 }, height: { ideal: 1080 } }, audio: false });
                } else {
                    throw firstError;
                }
            }
            const track = stream.getVideoTracks()[0];
            if (track) {
                track.onended = () => {
                    stopCamera();
                    showMessage("The camera disconnected. Reconnect it or choose Add scanned files.", "error");
                };
            }
            view.srcObject = stream;
            panel.hidden = false;
            await view.play().catch(() => {});
            await refreshCameraList(track ? track.getSettings().deviceId : "");
            if (captureBtn) captureBtn.disabled = !(view.videoWidth > 0);
            showMessage("");
        } catch {
            stopCamera();
            showMessage("Camera access failed. Check browser camera permissions or use Add scanned files.", "error");
        } finally {
            if (open) open.disabled = false;
        }
    }

    function validateSelectedFile(selected) {
        if (!selected) return "Choose a PDF, JPG, or PNG file, or capture a page with your camera.";
        if (selected.size < 1) return "The selected file is empty.";
        if (selected.size > MAX_UPLOAD_BYTES) {
            return "Exceeds the 8 MB per-file limit (" + formatSize(selected.size) + "). Split or scan at a lower resolution.";
        }
        const mimeOk = selected.type ? ALLOWED_MIME.has(selected.type) : false;
        const extOk = ALLOWED_EXT.test(selected.name || "");
        if (!mimeOk && !extOk) return "Unsupported file type. Upload a PDF, JPG, or PNG scan.";
        return "";
    }

    function isImageFile(f) {
        return f && (f.type === "image/jpeg" || f.type === "image/png" || /\.(?:jpe?g|png)$/i.test(f.name || ""));
    }

    function showImagePreview(selected, capturedFromCamera, dimensionsText = "") {
        revokePreview();
        if (!previewBox || !previewImg || !selected || !isImageFile(selected)) return;
        previewUrl = URL.createObjectURL(selected);
        previewImg.src = previewUrl;
        if (previewTitle) {
            previewTitle.textContent = capturedFromCamera ? "Last captured page (added to queue)" : "Selected scan preview";
        }
        if (previewMeta) {
            const parts = [formatSize(selected.size)];
            if (dimensionsText) parts.unshift(dimensionsText);
            previewMeta.textContent = selected.name + " · " + parts.join(" · ");
        }
        if (retakeBtn) retakeBtn.hidden = !capturedFromCamera;
        previewBox.hidden = false;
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
        if (fileSummary) {
            if (queue.length > 0) {
                const totalBytes = queue.reduce((acc, i) => acc + i.file.size, 0);
                fileSummary.textContent = queue.length + (queue.length === 1 ? " file queued" : " files queued") + " · " + formatSize(totalBytes) + " total";
                fileSummary.hidden = false;
            } else {
                fileSummary.textContent = "";
                fileSummary.hidden = true;
            }
        }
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
                : `${queue.length} ${queue.length === 1 ? "file" : "files"} queued for OCR`;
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
            title.textContent = item.file.name;
            const meta = document.createElement("small");
            meta.textContent = formatSize(item.file.size) + (item.message ? " · " + item.message : "");
            info.append(title, meta);

            const controls = document.createElement("div");
            controls.className = "batch-q-actions";

            if (item.state === "queued" || item.state === "error") {
                const sel = document.createElement("select");
                sel.className = "batch-q-type";
                sel.setAttribute("aria-label", "Category for " + item.file.name);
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
                    ? "Scanning OCR…"
                    : item.state === "extracted"
                        ? (item.readingCount + " tests ✓")
                        : item.state === "duplicate"
                            ? "Already uploaded"
                            : "Saved ✓";
                controls.appendChild(pill);
            }

            if (item.reviewUrl && (item.state === "extracted" || item.state === "saved" || item.state === "duplicate")) {
                const link = document.createElement("a");
                link.className = "batch-q-link";
                link.href = item.reviewUrl;
                link.textContent = isClinic ? "Review →" : "Open →";
                controls.appendChild(link);
            }

            if (!submitting && (item.state === "queued" || item.state === "error")) {
                const rm = document.createElement("button");
                rm.type = "button";
                rm.className = "batch-q-remove";
                rm.setAttribute("aria-label", "Remove " + item.file.name);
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

    function addFilesToQueue(fileList) {
        const chosen = Array.from(fileList || []);
        if (!chosen.length) return;
        const rejected = [];
        const defaultType = activeDocType();
        let lastValidImage = null;
        chosen.forEach(f => {
            const err = validateSelectedFile(f);
            if (err) {
                rejected.push(f.name + ": " + err);
                return;
            }
            const thumbUrl = isImageFile(f) ? URL.createObjectURL(f) : "";
            queue.push({
                id: ++itemSeq,
                file: f,
                docType: defaultType,
                state: "queued",
                message: "Ready for RapidOCR",
                thumbUrl,
                reviewUrl: "",
                reportUrl: "",
                readingCount: 0,
                panels: [],
            });
            if (isImageFile(f)) lastValidImage = f;
        });
        if (lastValidImage && chosen.length === 1) {
            showImagePreview(lastValidImage, false);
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

    if (file) {
        file.addEventListener("change", () => {
            stopCamera();
            if (file.files && file.files.length > 0) {
                addFilesToQueue(file.files);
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
        dropzone.addEventListener("drop", e => {
            e.preventDefault();
            dropzone.classList.remove("is-dragover");
            if (submitting) return;
            if (e.dataTransfer?.files?.length) {
                addFilesToQueue(e.dataTransfer.files);
            }
        });
    }

    if (clearQueueBtn) {
        clearQueueBtn.addEventListener("click", () => {
            if (submitting) return;
            queue.forEach(item => { if (item.thumbUrl) URL.revokeObjectURL(item.thumbUrl); });
            queue.length = 0;
            revokePreview();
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
    if (closeBtn) {
        closeBtn.addEventListener("click", () => {
            stopCamera();
            showMessage("");
        });
    }

    function canvasToJpegBlob(canvas, quality) {
        return new Promise(resolve => canvas.toBlob(resolve, "image/jpeg", quality));
    }

    if (captureBtn && view) {
        captureBtn.addEventListener("click", async () => {
            if (!view.videoWidth || !view.videoHeight) {
                showMessage("Wait for the live camera preview and try capturing again.", "warn");
                return;
            }
            captureBtn.disabled = true;
            const canvas = document.createElement("canvas");
            canvas.width = view.videoWidth;
            canvas.height = view.videoHeight;
            canvas.getContext("2d").drawImage(view, 0, 0);
            let blob = await canvasToJpegBlob(canvas, 0.93);
            if (blob && blob.size > MAX_UPLOAD_BYTES) blob = await canvasToJpegBlob(canvas, 0.82);
            if (!blob || blob.size > MAX_UPLOAD_BYTES) {
                captureBtn.disabled = false;
                showMessage("Could not capture a valid image under 8 MB. Try again.", "error");
                return;
            }
            captureCounter += 1;
            const capturedFile = new File([blob], "camera-scan-" + captureCounter + ".jpg", { type: "image/jpeg" });
            stopCamera();
            addFilesToQueue([capturedFile]);
            showImagePreview(capturedFile, true, canvas.width + "×" + canvas.height + " px");
            showMessage("Page #" + captureCounter + " added to your batch queue. Capture more pages or start scanning.");
            captureBtn.disabled = false;
        });
    }

    if (retakeBtn) {
        retakeBtn.addEventListener("click", () => {
            if (!submitting) startCamera(lastDeviceId);
        });
    }
    if (clearCaptureBtn) {
        clearCaptureBtn.addEventListener("click", () => {
            if (!submitting) revokePreview();
        });
    }

    function renderBatchSummary(stats, firstReviewUrl, mainCat) {
        if (!summaryBox) return;
        const panelsList = Array.from(stats.panels);
        const heading = stats.failed === 0
            ? "Batch scan & OCR complete"
            : "Batch finished with " + stats.failed + " file(s) needing attention";
        const parts = [];
        if (stats.uploaded > 0) parts.push(stats.uploaded + (stats.uploaded === 1 ? " scan saved" : " scans saved"));
        if (stats.readings > 0) parts.push(stats.readings + " lab values extracted via OCR");
        if (panelsList.length > 0) parts.push("Panels: " + panelsList.join(", "));
        if (stats.duplicates > 0) parts.push(stats.duplicates + " already uploaded");
        if (stats.failed > 0) parts.push(stats.failed + " failed (you can retry them)");

        summaryBox.replaceChildren();
        const strong = document.createElement("strong");
        strong.textContent = heading;
        const p = document.createElement("p");
        p.textContent = parts.join(" · ");
        const actions = document.createElement("div");
        actions.className = "actions";

        const viewUrl = resultsBase + "&cat=" + encodeURIComponent(mainCat === "other" ? "laboratory" : mainCat);
        const viewBtn = document.createElement("a");
        viewBtn.className = "button primary";
        viewBtn.href = viewUrl;
        viewBtn.textContent = "View uploaded results →";
        actions.appendChild(viewBtn);

        if (firstReviewUrl) {
            const revBtn = document.createElement("a");
            revBtn.className = "button secondary";
            revBtn.href = firstReviewUrl;
            revBtn.textContent = isClinic ? "Review first report" : "Open first report";
            actions.appendChild(revBtn);
        }

        summaryBox.className = "batch-summary-box" + (stats.failed > 0 ? " has-errors" : "");
        summaryBox.append(strong, p, actions);
        summaryBox.hidden = false;
    }

    upload.addEventListener("submit", async event => {
        event.preventDefault();
        if (submitting) return;

        const empSelect = upload.querySelector('select[name="employee_id"]');
        if (empSelect && !empSelect.value) {
            showMessage("Select an employee before uploading scanned reports.", "error");
            empSelect.focus();
            return;
        }
        const pending = queue.filter(i => i.state === "queued" || i.state === "error");
        if (pending.length === 0) {
            showMessage("Add at least one PDF, JPG, or PNG scan (or capture a page) before starting OCR.", "error");
            return;
        }

        submitting = true;
        stopCamera();
        if (submit) {
            submit.disabled = true;
            submit.textContent = "Scanning & extracting…";
        }
        if (open) open.disabled = true;
        if (uploadTrigger) uploadTrigger.disabled = true;
        if (clearQueueBtn) clearQueueBtn.disabled = true;
        if (summaryBox) summaryBox.hidden = true;
        showMessage("");

        if (progressBox) progressBox.hidden = false;
        const apeYearVal = upload.querySelector('input[name="ape_year"]')?.value ?? "";
        const empIdVal = empSelect ? empSelect.value : "";

        const stats = { uploaded: 0, duplicates: 0, failed: 0, readings: 0, panels: new Set() };
        let firstReviewUrl = "";
        const total = pending.length;

        for (let i = 0; i < total; i++) {
            const item = pending[i];
            item.state = "scanning";
            item.message = "Uploading & running RapidOCR…";
            renderQueue();

            const pctBefore = Math.round((i / total) * 100);
            if (progressLabel) progressLabel.textContent = `Scanning file ${i + 1} of ${total}: ${item.file.name}`;
            if (progressPct) progressPct.textContent = pctBefore + "%";
            if (progressBar) progressBar.value = pctBefore;

            const fd = new FormData();
            fd.append("csrf_token", csrfToken);
            fd.append("action", "upload_batch_item");
            fd.append("document_type", item.docType);
            fd.append("ape_year", apeYearVal);
            if (empIdVal) fd.append("employee_id", empIdVal);
            fd.append("report_file", item.file, item.file.name);

            try {
                const resp = await fetch(batchEndpoint, {
                    method: "POST",
                    body: fd,
                    credentials: "same-origin",
                    headers: { "X-Requested-With": "fetch" },
                });
                let data = null;
                try {
                    data = await resp.json();
                } catch {
                    data = null;
                }
                if (resp.ok && data && data.ok) {
                    item.state = data.status === "duplicate" ? "duplicate" : (data.reading_count > 0 ? "extracted" : "saved");
                    item.message = data.message || "Uploaded";
                    item.reviewUrl = data.review_url || data.report_url || "";
                    item.reportUrl = data.report_url || "";
                    item.readingCount = Number(data.reading_count || 0);
                    item.panels = Array.isArray(data.panels) ? data.panels : [];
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
                    item.message = (data && data.message) ? data.message : ("Upload failed (HTTP " + resp.status + ")");
                    stats.failed += 1;
                }
            } catch {
                item.state = "error";
                item.message = "Network error during upload. Check XAMPP and retry.";
                stats.failed += 1;
            }
            const pctAfter = Math.round(((i + 1) / total) * 100);
            if (progressPct) progressPct.textContent = pctAfter + "%";
            if (progressBar) progressBar.value = pctAfter;
            renderQueue();
        }

        if (progressLabel) {
            progressLabel.textContent = stats.failed === 0
                ? `Completed ${total} of ${total} ${total === 1 ? "file" : "files"}`
                : `Finished ${total} files (${stats.failed} failed)`;
        }

        submitting = false;
        if (submit) submit.disabled = false;
        if (open) open.disabled = false;
        if (uploadTrigger) uploadTrigger.disabled = false;
        if (clearQueueBtn) clearQueueBtn.disabled = false;
        renderQueue();
        renderBatchSummary(stats, firstReviewUrl, activeDocType());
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
        revokePreview();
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
        const code = syncOtpCode();
        if (code.length < digits.length) {
            event.preventDefault();
            showOtpError("Enter all 6 digits from your verification code.");
            const firstEmpty = digits.find(input => input.value === "") || digits[0];
            firstEmpty?.focus();
        }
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
// Triggers cheerful greeting waves on click/tap, strong-password completion, and subtle
// reactive perk-ups while the user types in the email, OTP, or password inputs.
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
        if (now - lastReactAt < 1400) return;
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
        }, 600);
    }

    mascotRigs.forEach(rig => {
        rig.addEventListener("click", triggerMascotWave);
    });

    window.addEventListener("mascot:wave", triggerMascotWave);

    // Subtle encouraging wave when typing into onboarding form inputs.
    document.querySelectorAll("#deped-email-local, [data-otp-digit], #reg-password, #reg-confirm-password").forEach(input => {
        input.addEventListener("input", triggerMascotReact);
    });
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

// --- 11. Shared Password Visibility Toggle (Sign In modal & Create Account Step 4) ---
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
        input.focus();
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

// --- 16. Profile Picture Instant Client Preview ([data-avatar-scope]) ---
document.querySelectorAll("[data-avatar-scope]").forEach(scope => {
    const input = scope.querySelector("[data-avatar-input]");
    const nameEl = scope.querySelector("[data-avatar-filename]");
    const card = scope.closest(".sec-profile-card");
    const previewBox = card ? card.querySelector("[data-avatar-preview-box]") : null;
    const previewImg = card ? card.querySelector("[data-avatar-preview-img]") : null;
    const fallback = card ? card.querySelector("[data-avatar-fallback]") : null;
    if (!input) return;

    let blobUrl = "";
    input.addEventListener("change", () => {
        const file = input.files && input.files[0];
        if (!file) return;
        if (nameEl) {
            nameEl.textContent = file.name;
        }
        if (previewImg) {
            if (blobUrl) URL.revokeObjectURL(blobUrl);
            blobUrl = URL.createObjectURL(file);
            previewImg.src = blobUrl;
            previewImg.hidden = false;
            if (fallback) fallback.hidden = true;
            if (previewBox) previewBox.classList.add("has-photo");
        }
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
// strip the redundant domain suffix immediately so it never doubles.
document.querySelectorAll("[data-email-local-input]").forEach(input => {
    const domain = (input.getAttribute("data-email-domain") || "deped.gov.ph").trim();
    const escaped = domain.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
    const suffixRe = new RegExp("(?:\\s*@" + escaped + ")+$", "i");

    const stripSuffix = (trimTrailingAt = false) => {
        const before = input.value;
        let next = before.replace(suffixRe, "");
        if (trimTrailingAt) {
            next = next.trim().replace(/@+$/, "");
        }
        if (next !== before) {
            input.value = next;
        }
    };

    input.addEventListener("input", () => stripSuffix(false));
    input.addEventListener("change", () => stripSuffix(true));
    input.addEventListener("blur", () => stripSuffix(true));
    if (input.form) {
        input.form.addEventListener("submit", () => stripSuffix(true));
    }
    if (input.value) stripSuffix(true);
});

// --- 20. Account Created Success Celebration -> Cinematic Welcome Rack-Focus Reveal ---
const welcomeSuccess = document.querySelector("[data-welcome-success]");
const welcomeStage = document.querySelector("[data-welcome-stage]");
if (welcomeSuccess && welcomeStage) {
    const doneBtn = welcomeSuccess.querySelector("[data-welcome-success-done]");
    let dismissed = false;

    const revealWelcome = () => {
        if (dismissed) return;
        dismissed = true;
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

    if (doneBtn) {
        doneBtn.addEventListener("click", revealWelcome);
    }
    document.addEventListener("keydown", event => {
        if (dismissed) return;
        if (event.key === "Escape") {
            event.preventDefault();
            revealWelcome();
        } else if (event.key === "Enter" && !(document.activeElement && document.activeElement.tagName === "A")) {
            event.preventDefault();
            revealWelcome();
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
})();
