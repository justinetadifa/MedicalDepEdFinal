// Only float Save when an edit needs saving. The form still works without this script.
(() => {
    const sheet = document.querySelector(".ape-sheet");
    if (!sheet) return;
    const form = sheet.querySelector(".ape-editor");
    const save = form.querySelector(".ape-save");
    const photo = sheet.querySelector(".ape-photo img");
    if (photo) {
        if (photo.complete && !photo.naturalWidth) photo.remove();
        else photo.addEventListener("error", () => photo.remove(), {once: true});
    }

    // Only height_m is submitted. The stored precision is one whole centimeter.
    const height = form.querySelector(".ape-height");
    const meters = form.elements.height_m;
    const centimeters = height.querySelector("#ape-centimeters");
    const units = height.querySelector(".ape-height-units");
    const conversion = height.querySelector("output");

    function syncHeight() {
        const inMeters = centimeters.disabled;
        const input = inMeters ? meters : centimeters;
        const target = inMeters ? centimeters : meters;
        if (!input.validity.valid) {
            conversion.textContent = "";
            return false;
        }
        const value = input.valueAsNumber;
        target.value = input.value === "" ? "" : inMeters ? String(Math.round(value * 100)) : (value / 100).toFixed(2);
        conversion.textContent = target.value === "" ? "" : target.value + (inMeters ? " cm" : " m");
        return true;
    }

    function selectUnit(unit) {
        if (!syncHeight()) {
            (centimeters.disabled ? meters : centimeters).reportValidity();
            return;
        }
        const inMeters = unit === "m";
        meters.hidden = !inMeters;
        centimeters.hidden = centimeters.disabled = inMeters;
        height.querySelector("label").htmlFor = inMeters ? meters.id : centimeters.id;
        units.querySelectorAll("button").forEach(button => {
            button.setAttribute("aria-pressed", String(button.dataset.unit === unit));
        });
        syncHeight();
    }

    height.querySelector(".ape-meter-suffix").hidden = true;
    units.hidden = false;
    selectUnit("cm");
    units.querySelectorAll("button").forEach(button => {
        button.addEventListener("click", () => selectUnit(button.dataset.unit));
    });
    height.addEventListener("input", syncHeight);
    height.addEventListener("change", syncHeight);
    window.addEventListener("pageshow", syncHeight);
    form.addEventListener("submit", syncHeight);

    const inputs = Array.from(form.querySelectorAll("input[name]:not([type=hidden]), textarea"));
    function updateSave() {
        save.classList.toggle("has-edits", inputs.some(input => input.value !== input.defaultValue));
    }
    form.addEventListener("input", updateSave);
    form.addEventListener("change", updateSave);
    window.addEventListener("pageshow", updateSave);

    // On phones the virtual keyboard can cover the fixed navigation and the focused input.
    const viewport = window.visualViewport;
    const mobile = window.matchMedia("(max-width: 900px)");
    let frame;
    function adjustViewport() {
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(() => {
            const field = document.activeElement;
            const editing = mobile.matches && sheet.contains(field) && field.matches("input, textarea");
            const keyboard = editing && viewport && viewport.scale === 1 && window.innerHeight - viewport.height > 120;
            document.body.classList.toggle("ape-keyboard", Boolean(keyboard));
            if (!editing) return;
            const dock = document.querySelector(".mobile-dock");
            const control = form.contains(field) && save.classList.contains("has-edits") ? save : dock;
            const bottom = keyboard ? viewport.offsetTop + viewport.height : control?.getBoundingClientRect().top;
            const box = field.getBoundingClientRect();
            if (box.bottom + 12 > bottom && box.height < bottom - 100) {
                window.scrollBy(0, box.bottom + 12 - bottom);
            }
        });
    }
    sheet.addEventListener("focusin", adjustViewport);
    sheet.addEventListener("focusout", adjustViewport);
    form.addEventListener("input", adjustViewport);
    viewport?.addEventListener("resize", adjustViewport);
})();
