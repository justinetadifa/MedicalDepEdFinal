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

// --- 3. Lab upload & built-in / USB document camera workflow (intake screen) ---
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
    const defaultSubmitText = submit.textContent;

    let stream;
    let previewUrl = "";
    let lastDeviceId = "";
    let fromCamera = false;
    let submitting = false;

    function formatSize(bytes) {
        if (bytes >= 1024 * 1024) {
            return (bytes / (1024 * 1024)).toFixed(2) + " MB";
        }
        return Math.max(1, Math.round(bytes / 1024)) + " KB";
    }

    function showMessage(message, kind = "") {
        status.textContent = message;
        status.className = kind ? "notice " + kind : "notice";
        status.hidden = !message;
    }

    function revokePreview() {
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
            previewUrl = "";
        }
        if (previewImg) {
            previewImg.removeAttribute("src");
        }
        if (previewBox) {
            previewBox.hidden = true;
        }
    }

    function updateFileSummary(selected) {
        if (!fileSummary) {
            return;
        }
        if (!selected) {
            fileSummary.textContent = "";
            fileSummary.hidden = true;
            return;
        }
        fileSummary.textContent = "Selected: " + selected.name + " (" + formatSize(selected.size) + ")";
        fileSummary.hidden = false;
    }

    function stopCamera() {
        if (stream) {
            stream.getTracks().forEach(track => {
                track.onended = null;
                track.stop();
            });
            stream = undefined;
        }
        view.srcObject = null;
        if (captureBtn) {
            captureBtn.disabled = true;
        }
        panel.hidden = true;
    }

    async function refreshCameraList(activeDeviceId) {
        if (!navigator.mediaDevices?.enumerateDevices) {
            return;
        }
        const devices = (await navigator.mediaDevices.enumerateDevices()).filter(device => device.kind === "videoinput");
        list.replaceChildren(
            ...devices.map((device, index) => new Option(device.label || "Camera " + (index + 1), device.deviceId))
        );
        if (activeDeviceId && devices.some(device => device.deviceId === activeDeviceId)) {
            list.value = activeDeviceId;
        } else if (list.options[0]) {
            list.value = list.options[0].value;
        }
        if (list.value) {
            lastDeviceId = list.value;
        }
    }

    async function startCamera(deviceId) {
        if (submitting) {
            return;
        }
        if (!navigator.mediaDevices?.getUserMedia) {
            showMessage("Camera access requires http://localhost or HTTPS. Use Upload file instead.", "error");
            return;
        }
        open.disabled = true;
        stopCamera();
        revokePreview();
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
                        video: { width: { ideal: 1920 }, height: { ideal: 1080 } },
                        audio: false,
                    });
                } else {
                    throw firstError;
                }
            }
            const track = stream.getVideoTracks()[0];
            if (track) {
                track.onended = () => {
                    stopCamera();
                    showMessage("The camera disconnected. Reconnect it or choose Upload file.", "error");
                };
            }
            view.srcObject = stream;
            const activeDevice = track ? track.getSettings().deviceId : "";
            await refreshCameraList(activeDevice);
            panel.hidden = false;
            if (captureBtn) {
                captureBtn.disabled = !(view.videoWidth > 0);
            }
            showMessage("");
        } catch {
            stopCamera();
            showMessage("Camera access failed. Check browser camera permissions or use Upload file.", "error");
        } finally {
            open.disabled = false;
        }
    }

    function validateSelectedFile(selected) {
        if (!selected) {
            return "Choose a PDF, JPG, or PNG file, or capture a page with your camera.";
        }
        if (selected.size < 1) {
            return "Try again. The selected file is empty.";
        }
        if (selected.size > MAX_UPLOAD_BYTES) {
            return "This file exceeds the 8 MB upload limit (" + formatSize(selected.size) + "). Split the report or scan at a lower resolution and try again.";
        }
        const mimeOk = selected.type ? ALLOWED_MIME.has(selected.type) : false;
        const extOk = ALLOWED_EXT.test(selected.name || "");
        if (!mimeOk && !extOk) {
            return "Unsupported file type. Upload a PDF, JPG, or PNG laboratory report.";
        }
        return "";
    }

    function showImagePreview(selected, capturedFromCamera, dimensionsText = "") {
        revokePreview();
        if (!previewBox || !previewImg || !selected) {
            return;
        }
        const isImage = selected.type === "image/jpeg" || selected.type === "image/png" || /\.(?:jpe?g|png)$/i.test(selected.name);
        if (!isImage) {
            return;
        }
        previewUrl = URL.createObjectURL(selected);
        previewImg.src = previewUrl;
        if (previewTitle) {
            previewTitle.textContent = capturedFromCamera ? "Captured page preview" : "Selected image preview";
        }
        if (previewMeta) {
            const parts = [formatSize(selected.size)];
            if (dimensionsText) {
                parts.unshift(dimensionsText);
            }
            previewMeta.textContent = (capturedFromCamera
                ? "Check that all text, numbers, and units are sharp before submitting · "
                : selected.name + " · ") + parts.join(" · ");
        }
        if (retakeBtn) {
            retakeBtn.hidden = !capturedFromCamera;
        }
        previewBox.hidden = false;
    }

    view.addEventListener("loadedmetadata", () => {
        if (captureBtn && view.videoWidth > 0) {
            captureBtn.disabled = false;
        }
    });

    if (uploadTrigger) {
        uploadTrigger.addEventListener("click", () => {
            if (!submitting) {
                file.click();
            }
        });
    }

    file.addEventListener("change", () => {
        stopCamera();
        fromCamera = false;
        const selected = file.files?.[0];
        if (!selected) {
            revokePreview();
            updateFileSummary(null);
            return;
        }
        const err = validateSelectedFile(selected);
        if (err) {
            file.value = "";
            revokePreview();
            updateFileSummary(null);
            showMessage(err, "error");
            return;
        }
        updateFileSummary(selected);
        showImagePreview(selected, false);
        showMessage("");
    });

    open.addEventListener("click", () => startCamera(lastDeviceId));
    list.addEventListener("change", () => {
        lastDeviceId = list.value;
        startCamera(list.value);
    });
    if (navigator.mediaDevices?.addEventListener) {
        navigator.mediaDevices.addEventListener("devicechange", () => {
            if (stream) {
                refreshCameraList(lastDeviceId);
            }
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

    if (captureBtn) {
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
            if (blob && blob.size > MAX_UPLOAD_BYTES) {
                blob = await canvasToJpegBlob(canvas, 0.82);
            }
            if (!blob) {
                captureBtn.disabled = false;
                showMessage("Try again. The camera could not capture the page.", "error");
                return;
            }
            if (blob.size > MAX_UPLOAD_BYTES) {
                captureBtn.disabled = false;
                showMessage("The captured image exceeds the 8 MB upload limit. Lower the camera resolution or upload a compressed file.", "error");
                return;
            }
            const capturedFile = new File([blob], "camera-report.jpg", { type: "image/jpeg" });
            const transfer = new DataTransfer();
            transfer.items.add(capturedFile);
            file.files = transfer.files;
            fromCamera = true;
            stopCamera();
            updateFileSummary(capturedFile);
            showImagePreview(capturedFile, true, canvas.width + "×" + canvas.height + " px");
            showMessage("Page captured. Review the preview below, select Retake if blurry, or submit.");
            submit.focus();
        });
    }

    if (retakeBtn) {
        retakeBtn.addEventListener("click", () => {
            if (submitting) {
                return;
            }
            file.value = "";
            fromCamera = false;
            revokePreview();
            updateFileSummary(null);
            startCamera(lastDeviceId);
        });
    }

    if (clearCaptureBtn) {
        clearCaptureBtn.addEventListener("click", () => {
            if (submitting) {
                return;
            }
            file.value = "";
            fromCamera = false;
            revokePreview();
            updateFileSummary(null);
            showMessage("");
        });
    }

    upload.addEventListener("submit", event => {
        if (submitting) {
            event.preventDefault();
            return;
        }
        const selected = file.files?.[0];
        const err = validateSelectedFile(selected);
        if (err) {
            event.preventDefault();
            showMessage(err, "error");
            return;
        }
        submitting = true;
        stopCamera();
        submit.disabled = true;
        submit.textContent = "Reading report…";
        if (open) open.disabled = true;
        if (uploadTrigger) uploadTrigger.disabled = true;
        if (retakeBtn) retakeBtn.disabled = true;
        if (clearCaptureBtn) clearCaptureBtn.disabled = true;
        showMessage("Reading report… Please wait while the file is processed.");
    });

    window.addEventListener("pageshow", () => {
        submitting = false;
        submit.disabled = false;
        submit.textContent = defaultSubmitText;
        if (open) open.disabled = false;
        if (uploadTrigger) uploadTrigger.disabled = false;
        if (retakeBtn) retakeBtn.disabled = false;
        if (clearCaptureBtn) clearCaptureBtn.disabled = false;
    });

    // Always release hardware camera tracks and revoke blob preview URLs when leaving the page.
    window.addEventListener("pagehide", () => {
        stopCamera();
        revokePreview();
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
