// Refresh the in-app bell only while the workspace is visible. Never reload an editor.
(() => {
    const dialog = document.querySelector("#lab-notifications");
    if (!dialog) return;
    const bells = document.querySelectorAll("[data-lab-bell]");
    const list = dialog.querySelector("[data-lab-events]");
    const summary = dialog.querySelector("[data-lab-summary]");
    const showLatest = dialog.querySelector("[data-lab-update]");
    const markRead = dialog.querySelector("[data-lab-read]");
    const announce = document.querySelector("[data-lab-announce]");
    const latestCard = document.querySelector("[data-lab-latest]");
    const clinic = dialog.dataset.scope === "clinic";
    const template = document.querySelector("#lab-event-template");
    const scroller = dialog.querySelector(".lab-event-scroll");
    const filters = dialog.querySelector(".lab-filters");
    const tabs = filters.querySelectorAll("[data-lab-filter]");
    const empty = dialog.querySelector("[data-lab-empty]");
    const more = dialog.querySelector("[data-lab-more]");
    let feed;
    let category = "all";
    let cursor;
    let paging;
    let timer;
    let request;

    function reportLink(item) {
        const link = template.content.firstElementChild.cloneNode(true);
        link.href = "?page=" + (clinic ? "review" : "report") + "&id=" + item.id;
        link.dataset.type = item.type;
        link.dataset.report = item.id;
        link.classList.toggle("is-new", item.new);
        const reviewer = item.reviewerRole ? item.name + ", " + item.reviewerRole : item.name;
        link.setAttribute("aria-label", (item.new ? "Unread. " : "") + reviewer + ". " + item.division +
            ". " + item.label + ". Report " + item.id + ". " + item.time);
        const portrait = link.querySelector(".lab-portrait");
        portrait.textContent = item.initials;
        if (item.avatar) {
            const img = new Image();
            img.alt = "";
            img.decoding = "async";
            img.loading = "lazy";
            img.addEventListener("error", () => img.remove(), {once: true});
            img.src = item.avatar;
            portrait.append(img);
        }
        const name = link.querySelector("b");
        name.textContent = item.name;
        if (item.reviewerRole) {
            const role = document.createElement("span");
            role.className = "lab-reviewer-role";
            role.textContent = "· " + item.reviewerRole;
            name.append(" ", role);
        }
        const time = link.querySelector("time");
        time.dateTime = item.date;
        time.textContent = item.time;
        link.querySelector(".lab-event-division").textContent = item.division;
        link.querySelector(".lab-event-type").textContent = item.badge;
        link.querySelector(".lab-event-id").textContent = "Report #" + item.id;
        return link;
    }

    function updateListState(hasMore) {
        more.hidden = !hasMore;
        more.disabled = false;
        more.textContent = "Show more";
        empty.hidden = !!list.childElementCount || hasMore;
        empty.querySelector("span").textContent = category === "unread" ? "You’re all caught up"
            : category === "all" ? "No lab updates yet" : "No updates in this category";
    }

    // Older pages are filtered on the server, so a rare correction can be found beyond the first 20.
    async function loadMore() {
        if (paging || !cursor || more.hidden) return;
        const current = new AbortController();
        paging = current;
        const timeout = setTimeout(() => current.abort(), 12000);
        more.disabled = true;
        more.textContent = "Loading…";
        try {
            const url = new URL(dialog.dataset.endpoint, location.href);
            url.searchParams.set("before", cursor);
            url.searchParams.set("category", category);
            const response = await fetch(url, {cache: "no-store", signal: current.signal});
            if (current !== paging) return;
            if ([401, 403].includes(response.status)) return sessionChanged();
            if (!response.ok) throw new Error();
            const page = await response.json();
            if (current !== paging) return;
            list.append(...page.items.map(reportLink));
            cursor = page.items.at(-1)?.event;
            updateListState(page.more);
        } catch {
            if (current === paging) {
                more.disabled = false;
                more.textContent = "Retry loading older updates";
            }
        } finally {
            clearTimeout(timeout);
            if (current === paging) paging = null;
        }
    }

    function showCategory(next, reset = false) {
        paging?.abort();
        paging = null;
        category = next;
        showLatest.hidden = true;
        summary.hidden = false;
        tabs.forEach(tab => tab.setAttribute("aria-pressed", String(tab.dataset.labFilter === category)));
        if (reset) scroller.scrollTop = 0;
        const items = feed.items.filter(item => category === "all" || (category === "unread" ? item.new : item.type === category));
        const focused = list.contains(document.activeElement) ? document.activeElement.dataset.report : null;
        list.replaceChildren(...items.map(reportLink));
        if (focused) list.querySelector('[data-report="' + focused + '"]')?.focus({preventScroll: true});
        cursor = feed.items.at(-1)?.event;
        const hasMore = feed.more && (category !== "unread" || feed.unread > items.length);
        updateListState(hasMore);
        if (hasMore && items.length < 5) loadMore();
    }

    function sessionChanged() {
        request?.abort();
        request = null;
        clearTimeout(timer);
        render({items: [], latest: 0, unread: 0, total: 0, pending: 0, more: false});
        summary.textContent = "Session changed. Refresh this page to continue.";
    }

    function render(data) {
        if (feed && data.latest > feed.latest && data.unread) {
            announce.textContent = "New lab notification. " + data.items[0].label;
        }
        const status = data.total ? data.unread + " unread · " + data.total + " total" : "No notifications";
        if (summary.textContent !== status) summary.textContent = status;
        markRead.hidden = !data.unread;
        const changed = !feed || feed.total !== data.total || feed.unread !== data.unread ||
            JSON.stringify(feed.items) !== JSON.stringify(data.items);
        if (!changed && feed.pending === data.pending) return;
        feed = data;
        filters.hidden = data.total < 4;
        dialog.classList.toggle("has-many", data.total >= 4);
        bells.forEach(bell => {
            const count = bell.querySelector("span");
            count.textContent = data.unread > 99 ? "99+" : data.unread;
            count.hidden = !data.unread;
            bell.setAttribute("aria-label", "Lab notifications, " + data.unread + " unread");
        });
        if (changed && dialog.open) {
            // Keep older pages still while someone reads them. Catch up when they return to the top.
            if (!filters.hidden && scroller.scrollTop > 1 && (data.unread || category !== "unread")) {
                showLatest.hidden = false;
                summary.hidden = true;
                if (!data.unread) {
                    list.querySelectorAll(".is-new").forEach(link => {
                        link.classList.remove("is-new");
                        link.setAttribute("aria-label", link.getAttribute("aria-label").replace(/^Unread\. /, ""));
                    });
                }
            } else {
                showCategory(filters.hidden ? "all" : category);
            }
        }
        if (!clinic) return;
        document.querySelectorAll("[data-pending-total]").forEach(node => {
            node.textContent = data.pending.toLocaleString();
        });
        document.querySelectorAll("[data-pending-label]").forEach(node => {
            const label = node.dataset.pendingLabel;
            node.textContent = !data.pending ? "Clear" : label === "Queue" ? label : data.pending + " " + label;
            node.classList.toggle("is-gold", !!data.pending);
            node.classList.toggle("is-mint", !data.pending);
            const row = node.closest(".hrd-check-row");
            if (row) {
                row.classList.toggle("is-focus", !!data.pending);
                row.classList.toggle("is-done", !data.pending);
                const circle = row.querySelector(".hrd-check-circle");
                circle.classList.toggle("is-checked", !data.pending);
                circle.textContent = data.pending ? "" : "✓";
            }
        });
        document.querySelectorAll("[data-lab-pending]").forEach(badge => {
            badge.textContent = data.pending;
            badge.hidden = !data.pending;
            badge.setAttribute("aria-label", data.pending + " pending reports");
        });
        if (latestCard && changed) {
            latestCard.hidden = !data.items.length;
            latestCard.replaceChildren(latestCard.querySelector("h2"), ...data.items.slice(0, 3).map(reportLink));
        }
    }

    async function refresh(seen = 0) {
        clearTimeout(timer);
        if (document.hidden) return;
        if (request && !seen) return;
        request?.abort();
        const current = new AbortController();
        request = current;
        const timeout = setTimeout(() => current.abort(), 12000);
        const options = { cache: "no-store", signal: current.signal };
        if (seen) {
            options.method = "POST";
            options.body = new URLSearchParams({seen, csrf_token: dialog.dataset.csrf});
            markRead.disabled = true;
        }
        try {
            const response = await fetch(dialog.dataset.endpoint, options);
            if (request !== current) return;
            if ([401, 403].includes(response.status)) return sessionChanged();
            if (!response.ok) throw new Error();
            const data = await response.json();
            if (request === current) render(data);
        } catch {
            if (request === current) summary.textContent = "Updates paused. Retrying…";
        } finally {
            clearTimeout(timeout);
            if (request === current) {
                request = null;
                markRead.disabled = false;
                if (!document.hidden) timer = setTimeout(refresh, 8000);
            }
        }
    }

    bells.forEach(bell => bell.addEventListener("click", () => {
        bell.setAttribute("aria-expanded", "true");
        dialog.showModal();
        if (feed) showCategory("all", true);
        refresh();
    }));
    dialog.addEventListener("close", () => {
        paging?.abort();
        paging = null;
        bells.forEach(b => b.setAttribute("aria-expanded", "false"));
    });
    more.addEventListener("click", loadMore);
    showLatest.addEventListener("click", () => showCategory(category, true));
    scroller.addEventListener("scroll", () => {
        if (!showLatest.hidden && scroller.scrollTop <= 1 && dialog.open) showCategory(category, true);
    }, {passive: true});
    tabs.forEach(tab => tab.addEventListener("click", () => {
        if (tab.dataset.labFilter !== category) showCategory(tab.dataset.labFilter, true);
    }));
    dialog.querySelector("[data-lab-close]").addEventListener("click", () => dialog.close());
    dialog.addEventListener("click", event => {
        if (event.target !== dialog) return;
        const box = dialog.getBoundingClientRect();
        if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) dialog.close();
    });
    markRead.addEventListener("click", () => refresh(feed?.latest));
    document.addEventListener("visibilitychange", () => document.hidden ? clearTimeout(timer) : refresh());
    window.addEventListener("pageshow", () => refresh());
    refresh();
})();
